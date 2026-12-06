<?php

use App\Core\Filament\Pages\UserManual;
use App\Core\Licensing\Modules;
use App\Core\Manual\Manual;
use App\Core\Manual\ManualChapter;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Illuminate\Support\Facades\File;

/**
 * Admin → Help → User manual (docs/user-manual.md). The content checks keep the
 * chapters, their screenshots, links and screens.json in step as features are added.
 */
function manualChapters(): array
{
    return app(Manual::class)->chapters();
}

/** @return array<string, array{0: string}> every chapter file, for datasets (read before the app boots) */
function manualChapterFiles(): array
{
    $files = [];
    foreach (glob(dirname(__DIR__, 4).'/resources/manual/*.md') ?: [] as $path) {
        $files[basename($path)] = [$path];
    }

    return $files;
}

/** A Manual reading fixture chapters from a temporary folder. */
function manualWithChapters(array $chapters): Manual
{
    $directory = storage_path('framework/testing/manual-'.uniqid());
    File::ensureDirectoryExists($directory);
    foreach ($chapters as $slug => $text) {
        File::put("{$directory}/{$slug}.md", $text);
    }
    test()->beforeApplicationDestroyed(fn () => File::deleteDirectory($directory));

    return new Manual(app(Modules::class), $directory);
}

describe('content', function (): void {
    it('reads every chapter, each with a unique place in the reading order', function (): void {
        $chapters = manualChapters();

        expect($chapters)->not->toBeEmpty()
            ->and(array_map(fn (ManualChapter $c): int => $c->order, $chapters))->toEqual(array_unique(array_map(fn (ManualChapter $c): int => $c->order, $chapters)));
    });

    it('shows only screenshots that exist and are listed in screens.json', function (string $path): void {
        $listed = array_column(json_decode(File::get(resource_path('manual/screens.json')), true)['shots'], 'file');
        preg_match_all('/!\[[^\]]*\]\(([^)\s]+)/', File::get($path), $images);

        $missing = array_filter($images[1], fn (string $image): bool => ! is_file(public_path('manual/'.$image)));
        $unlisted = array_filter($images[1], fn (string $image): bool => ! in_array(basename($image), $listed, true));

        expect($missing)->toBe([], 'Take these screenshots: node capture.mjs (docs/user-manual.md)')
            ->and($unlisted)->toBe([], 'Add these screenshots to resources/manual/screens.json');
    })->with(manualChapterFiles());

    it('links only to chapters that exist', function (string $path): void {
        preg_match_all('/\]\(([a-z0-9-]+)\.md(#[\w-]+)?\)/', File::get($path), $links);

        $broken = array_filter($links[1], fn (string $slug): bool => ! is_file(resource_path("manual/{$slug}.md")));

        expect($broken)->toBe([]);
    })->with(manualChapterFiles());

    it('uses every screenshot in screens.json in a chapter', function (): void {
        $text = collect(glob(resource_path('manual/*.md')))->map(fn (string $path): string => File::get($path))->implode("\n");

        foreach (json_decode(File::get(resource_path('manual/screens.json')), true)['shots'] as $shot) {
            expect($text)->toContain('screens/'.$shot['file']);
        }
    });

    it('names a real admin screen for "Open this screen"', function (): void {
        foreach (manualChapters() as $chapter) {
            if ($chapter->screen !== null) {
                expect(class_exists($chapter->screen))->toBeTrue("{$chapter->slug}: {$chapter->screen} does not exist")
                    ->and(is_subclass_of($chapter->screen, Page::class) || is_subclass_of($chapter->screen, Resource::class))->toBeTrue();
            }
        }
    });
});

describe('rendering', function (): void {
    it('turns the short codes into callouts, markers, keys and framed screenshots', function (): void {
        $manual = manualWithChapters(['demo' => <<<'MD'
            ---
            title: Demo
            summary: A demo chapter.
            part: Getting started
            order: 1
            icon: heroicon-o-sparkles
            ---
            ## First section

            > [!TIP]
            > Press [[kbd:Ctrl+S]] to save.

            Click **Save** [[2]].

            ![The screen](screens/demo.png)

            See [the other chapter](other.md#a-section).

            <script>alert(1)</script>

            3. Third step, after a table
            MD]);

        $rendered = $manual->render($manual->chapters()[0], fn (string $slug): string => "/admin/manual?chapter={$slug}");

        expect($rendered['sections'])->toBe([['id' => 'first-section', 'title' => 'First section']])
            ->and($rendered['html'])
            ->toContain('<h2 id="first-section">')
            ->toContain('pos-manual-callout pos-manual-callout-tip')
            ->toContain('<kbd>Ctrl+S</kbd>')
            ->toContain('<span class="pos-manual-mark">2</span>')
            ->toContain('<figure class="pos-manual-figure">')
            ->toContain(asset('manual/screens/demo.png'))
            ->toContain('<figcaption>The screen</figcaption>')
            ->toContain('href="/admin/manual?chapter=other#a-section"')
            ->toContain('<ol start="3" style="counter-reset: pos-step 2">')
            ->not->toContain('<script>');
    });

    it('refuses a chapter with missing front matter', function (): void {
        $manual = manualWithChapters(['broken' => "---\ntitle: Broken\n---\nText"]);

        $manual->chapters();
    })->throws(RuntimeException::class, 'has no "summary"');

    it('hides a chapter whose module is off', function (): void {
        config(['pos.modules.Rooms' => false]);
        app()->forgetInstance(Modules::class);
        $user = signInAs('admin');

        $manual = manualWithChapters(['rooms' => "---\ntitle: Rooms\nsummary: Book rooms.\npart: Rooms\norder: 1\nicon: heroicon-o-key\nmodule: Rooms\n---\nText"]);

        expect($manual->chaptersFor($user))->toBe([]);
    });
});

it('shows a chapter to its roles and to admins only', function (): void {
    $manual = manualWithChapters(['cash' => "---\ntitle: Take a payment\nsummary: Pay a bill.\npart: Daily work\norder: 1\nicon: heroicon-o-banknotes\nroles: [cashier]\n---\nText"]);
    $chapter = $manual->chapters()[0];

    expect($chapter->roles)->toBe(['cashier'])
        ->and($manual->canRead(signInAs('admin'), $chapter))->toBeTrue()
        ->and($manual->canRead(signInAs('manager'), $chapter))->toBeFalse()
        ->and($manual->canRead(signInAs('cashier'), $chapter))->toBeTrue();
});

describe('the page', function (): void {
    it('is in the menu for admins and managers, and opens a chapter', function (string $role): void {
        signInAs($role);

        $this->get(UserManual::getUrl())->assertOk()->assertSee('User manual')->assertSee('Welcome to the admin portal');
        $this->get(UserManual::chapterUrl('welcome'))->assertOk()->assertSee('Sign in')->assertSee('Setting up a new installation');
    })->with(['admin', 'manager']);

    it('shows a manager only the chapters for screens a manager can open', function (): void {
        signInAs('manager');

        $this->get(UserManual::getUrl())
            ->assertSee('POS settings')
            ->assertSee('Terminals and pairing a device')
            ->assertDontSee('Outlets and order types');
        $this->get(UserManual::chapterUrl('outlets'))->assertNotFound();
    });

    it('answers 404 for a chapter that does not exist', function (): void {
        signInAs('admin');

        $this->get(UserManual::chapterUrl('no-such-chapter'))->assertNotFound();
    });

    it('keeps staff who are not admins or managers out', function (): void {
        signInAs('cashier');

        $this->get(UserManual::getUrl())->assertForbidden();
    });

    it('renders every chapter for an admin', function (): void {
        signInAs('admin');

        foreach (manualChapters() as $chapter) {
            $this->get(UserManual::chapterUrl($chapter->slug))->assertOk()->assertSee($chapter->title);
        }
    });
});
