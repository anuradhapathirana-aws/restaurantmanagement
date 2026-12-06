<?php

namespace App\Core\Manual;

use App\Core\Licensing\Modules;
use App\Models\User;
use Closure;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkProcessor;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\StringContainerHelper;
use RuntimeException;

/**
 * The user manual (Admin → Help → User manual): Markdown chapters in resources/manual,
 * screenshots in public/manual/screens. How to write a chapter: docs/user-manual.md.
 *
 * Chapter files are trusted repository content, but raw HTML in them is still escaped;
 * the few extras (callouts, numbered markers, keys) are short codes, see render().
 */
final class Manual
{
    /** Callout short codes (GitHub's alert syntax) and their titles. */
    private const CALLOUTS = [
        'NOTE' => 'Note',
        'TIP' => 'Tip',
        'IMPORTANT' => 'Important',
        'WARNING' => 'Caution',
    ];

    /**
     * @param  string|null  $directory  the chapters' folder; resources/manual unless a test gives another
     */
    public function __construct(
        private readonly Modules $modules,
        private readonly ?string $directory = null,
    ) {}

    public function directory(): string
    {
        return $this->directory ?? resource_path('manual');
    }

    /**
     * Every chapter, in reading order (parts in the order of their first chapter).
     *
     * @return list<ManualChapter>
     */
    public function chapters(): array
    {
        $chapters = [];
        foreach (glob($this->directory().'/*.md') ?: [] as $path) {
            $chapters[] = $this->load($path);
        }

        usort($chapters, fn (ManualChapter $a, ManualChapter $b): int => [$a->order, $a->slug] <=> [$b->order, $b->slug]);

        return $chapters;
    }

    /**
     * The chapters this user may read: the module is on, the user is an admin or has one
     * of the roles, and the user can open the screen the chapter explains.
     *
     * @return list<ManualChapter>
     */
    public function chaptersFor(User $user): array
    {
        return array_values(array_filter($this->chapters(), fn (ManualChapter $chapter): bool => $this->canRead($user, $chapter)));
    }

    public function canRead(User $user, ManualChapter $chapter): bool
    {
        if ($chapter->module !== null && ! $this->modules->isEnabled($chapter->module)) {
            return false;
        }

        // Admins read every chapter, so they can train the staff the chapter is for.
        if ($chapter->roles !== [] && ! $user->hasRole('admin') && ! $user->hasAnyRole($chapter->roles)) {
            return false;
        }

        if ($chapter->screen !== null) {
            return class_exists($chapter->screen) && $chapter->screen::canAccess();
        }

        return true;
    }

    /**
     * The chapter's HTML and its sections (level-2 headings, for "On this page").
     *
     * @param  Closure(string): string  $chapterUrl  slug → URL of that chapter
     * @return array{html: string, sections: list<array{id: string, title: string}>}
     */
    public function render(ManualChapter $chapter, Closure $chapterUrl): array
    {
        $sections = [];

        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'heading_permalink' => [
                'insert' => HeadingPermalinkProcessor::INSERT_NONE,
                'apply_id_to_heading' => true,
                'id_prefix' => '',
                'fragment_prefix' => '',
                'min_heading_level' => 2,
                'max_heading_level' => 3,
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $environment->addExtension(new HeadingPermalinkExtension);

        // After the permalink processor (-100), so headings already have their ids.
        $environment->addEventListener(DocumentParsedEvent::class, function (DocumentParsedEvent $event) use ($chapterUrl, &$sections): void {
            foreach ($event->getDocument()->iterator() as $node) {
                if ($node instanceof Image) {
                    $node->setUrl(self::imageUrl($node->getUrl()));
                } elseif ($node instanceof Link) {
                    $node->setUrl(self::linkUrl($node->getUrl(), $chapterUrl));
                } elseif ($node instanceof Heading && $node->getLevel() === 2) {
                    $id = $node->data->get('attributes/id', null);
                    if (is_string($id) && $id !== '') {
                        $sections[] = ['id' => $id, 'title' => StringContainerHelper::getChildText($node)];
                    }
                }
            }
        }, -200);

        $html = (string) (new MarkdownConverter($environment))->convert($this->body($chapter->path));

        return ['html' => self::decorate($html), 'sections' => $sections];
    }

    /** A screenshot path like screens/outlets-list.png is served from public/manual. */
    private static function imageUrl(string $url): string
    {
        return preg_match('#^(https?:)?/#', $url) === 1 ? $url : asset('manual/'.ltrim($url, './'));
    }

    /** A link to another chapter (terminals.md or terminals.md#pair-a-device) opens it in the manual. */
    private static function linkUrl(string $url, Closure $chapterUrl): string
    {
        if (preg_match('/^([a-z0-9-]+)\.md(#[\w-]+)?$/', $url, $match) !== 1) {
            return $url;
        }

        return $chapterUrl($match[1]).($match[2] ?? '');
    }

    /**
     * Short codes in the rendered HTML:
     * - a paragraph holding only an image → a framed figure with a caption (title, else alt text);
     * - "> [!TIP]" (NOTE, TIP, IMPORTANT, WARNING) → a coloured callout box;
     * - [[1]] → a numbered marker matching the numbers drawn on a screenshot;
     * - [[kbd:Ctrl+S]] → a keyboard key;
     * - a numbered list that starts at 3 (after a table) → its steps count on from 3.
     */
    private static function decorate(string $html): string
    {
        $html = (string) preg_replace_callback(
            '#<p><img src="([^"]+)" alt="([^"]*)"(?: title="([^"]*)")? /></p>#',
            fn (array $m): string => '<figure class="pos-manual-figure"><a href="'.$m[1].'" target="_blank" rel="noopener">'
                .'<img src="'.$m[1].'" alt="'.$m[2].'" loading="lazy"></a>'
                .'<figcaption>'.(($m[3] ?? '') !== '' ? $m[3] : $m[2]).'</figcaption></figure>',
            $html,
        );

        $html = (string) preg_replace_callback(
            '#<blockquote>\s*<p>\[!('.implode('|', array_keys(self::CALLOUTS)).')\]\s*#',
            fn (array $m): string => '<blockquote class="pos-manual-callout pos-manual-callout-'.strtolower($m[1]).'">'
                .'<p class="pos-manual-callout-title">'.self::CALLOUTS[$m[1]].'</p><p>',
            $html,
        );

        // A numbered list that goes on after a table or picture keeps counting from its start number.
        $html = (string) preg_replace_callback(
            '#<ol start="(\d+)">#',
            fn (array $m): string => '<ol start="'.$m[1].'" style="counter-reset: pos-step '.((int) $m[1] - 1).'">',
            $html,
        );

        $html = (string) preg_replace('#\[\[(\d{1,2})\]\]#', '<span class="pos-manual-mark">$1</span>', $html);

        return (string) preg_replace('#\[\[kbd:([^\]<]{1,30})\]\]#', '<kbd>$1</kbd>', $html);
    }

    private function load(string $path): ManualChapter
    {
        $meta = $this->frontMatter($path);
        $slug = basename($path, '.md');

        foreach (['title', 'summary', 'part', 'order', 'icon'] as $required) {
            if (! isset($meta[$required]) || $meta[$required] === '' || $meta[$required] === []) {
                throw new RuntimeException("Manual chapter {$slug}.md has no \"{$required}\" in its front matter.");
            }
        }

        $roles = $meta['roles'] ?? [];

        return new ManualChapter(
            slug: $slug,
            title: (string) $meta['title'],
            summary: (string) $meta['summary'],
            part: (string) $meta['part'],
            order: (int) $meta['order'],
            icon: (string) $meta['icon'],
            roles: is_array($roles) ? $roles : [$roles],
            module: isset($meta['module']) ? (string) $meta['module'] : null,
            feature: isset($meta['feature']) ? (string) $meta['feature'] : null,
            screen: isset($meta['screen']) ? (string) $meta['screen'] : null,
            path: $path,
        );
    }

    /**
     * The flat front matter between the two "---" lines: "key: value", or "key: [a, b]" for a list.
     * (No YAML library: symfony/yaml is only a development package here.)
     *
     * @return array<string, string|list<string>>
     */
    private function frontMatter(string $path): array
    {
        $text = (string) file_get_contents($path);
        if (preg_match('/\A---\R(.*?)\R---\R/s', $text, $block) !== 1) {
            throw new RuntimeException('Manual chapter '.basename($path).' has no front matter.');
        }

        $meta = [];
        foreach (preg_split('/\R/', $block[1]) ?: [] as $line) {
            if (trim($line) === '' || str_starts_with(trim($line), '#')) {
                continue;
            }
            if (preg_match('/^([a-z_]+):\s*(.*)$/', $line, $pair) !== 1) {
                throw new RuntimeException('Manual chapter '.basename($path).": can't read the front matter line \"{$line}\".");
            }

            $value = trim($pair[2]);
            $meta[$pair[1]] = preg_match('/^\[(.*)\]$/', $value, $list) === 1
                ? array_values(array_filter(array_map(fn (string $item): string => trim($item, " \"'"), explode(',', $list[1])), fn (string $item): bool => $item !== ''))
                : trim($value, "\"'");
        }

        return $meta;
    }

    private function body(string $path): string
    {
        return (string) preg_replace('/\A---\R.*?\R---\R/s', '', (string) file_get_contents($path), 1);
    }
}
