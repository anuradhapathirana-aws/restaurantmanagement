<?php

namespace App\Core\Filament\Pages;

use App\Core\Manual\Manual;
use App\Core\Manual\ManualChapter;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Admin → Help → User manual: how to use each screen, step by step, with the real screens.
 * Chapters are Markdown files in resources/manual (docs/user-manual.md). Each user sees
 * only the chapters for their role, their screens and the modules that are on.
 */
class UserManual extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Help';

    protected static ?string $navigationLabel = 'User manual';

    protected static ?string $title = 'User manual';

    protected static ?string $slug = 'manual';

    protected string $view = 'filament.pages.user-manual';

    #[Url]
    public string $chapter = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->canAccessPanel(filament()->getCurrentOrDefaultPanel()) && ! $user->isStorekeeperOnly();
    }

    public function mount(): void
    {
        abort_if($this->chapter !== '' && $this->current() === null, 404);
    }

    public function getTitle(): string
    {
        $current = $this->current();

        return $current === null ? 'User manual' : $current->title;
    }

    public function getBreadcrumbs(): array
    {
        $current = $this->current();

        return $current === null
            ? []
            : [self::getUrl() => 'User manual', $current->part, $current->title];
    }

    protected function getHeaderActions(): array
    {
        $screen = $this->current()?->screen;

        return [
            Action::make('openScreen')
                ->label('Open this screen')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->visible($screen !== null)
                ->url(fn (): ?string => $screen === null ? null : $screen::getUrl()),
            Action::make('print')
                ->label('Print')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->alpineClickHandler('window.print()'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $chapters = $this->chapters();
        $current = $this->current();
        $index = $current === null ? null : array_search($current, $chapters, false);

        $parts = [];
        foreach ($chapters as $chapter) {
            $parts[$chapter->part][] = $chapter;
        }

        return [
            'parts' => $parts,
            'current' => $current,
            'rendered' => $current === null ? null : app(Manual::class)->render($current, fn (string $slug): string => self::chapterUrl($slug)),
            'previous' => is_int($index) ? ($chapters[$index - 1] ?? null) : null,
            'next' => is_int($index) ? ($chapters[$index + 1] ?? null) : null,
            'businessName' => (string) app(SettingsRepository::class)->for()->string('business.name'),
        ];
    }

    public static function chapterUrl(string $slug): string
    {
        return self::getUrl(['chapter' => $slug]);
    }

    /** @return list<ManualChapter> */
    private function chapters(): array
    {
        /** @var User $user */
        $user = auth()->user();

        return app(Manual::class)->chaptersFor($user);
    }

    private function current(): ?ManualChapter
    {
        if ($this->chapter === '') {
            return null;
        }

        foreach ($this->chapters() as $chapter) {
            if ($chapter->slug === $this->chapter) {
                return $chapter;
            }
        }

        return null;
    }
}
