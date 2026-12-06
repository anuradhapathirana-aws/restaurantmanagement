<?php

namespace App\Core\Manual;

/**
 * One chapter of the user manual: a Markdown file in resources/manual with front matter
 * (docs/user-manual.md describes every key).
 */
final readonly class ManualChapter
{
    /**
     * @param  list<string>  $roles  who the chapter is for; empty = everyone who opens the panel
     * @param  class-string|null  $screen  the Filament page or resource the chapter explains
     */
    public function __construct(
        public string $slug,
        public string $title,
        public string $summary,
        public string $part,
        public int $order,
        public string $icon,
        public array $roles,
        public ?string $module,
        public ?string $feature,
        public ?string $screen,
        public string $path,
    ) {}
}
