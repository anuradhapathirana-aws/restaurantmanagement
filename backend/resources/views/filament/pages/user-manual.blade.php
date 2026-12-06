{{-- Admin → Help → User manual (App\Core\Filament\Pages\UserManual). Styles: public/css/admin.css, "User manual". --}}
@php
    use App\Core\Filament\Pages\UserManual;

    $roleNames = fn (array $roles): string => implode(', ', array_map(fn (string $role): string => ucfirst($role), $roles));
@endphp

<x-filament-panels::page>
    <div class="pos-manual">
        {{-- Contents: every chapter this user may read, by part; the open chapter lists its sections. --}}
        <nav class="pos-manual-toc" aria-label="Manual contents">
            <a href="{{ UserManual::getUrl() }}" wire:navigate @class(['pos-manual-toc-home', 'is-active' => $current === null])>
                <x-filament::icon icon="heroicon-o-home" class="pos-manual-toc-icon" />
                <span>Manual home</span>
            </a>

            @foreach ($parts as $part => $chapters)
                <p class="pos-manual-toc-part">{{ $part }}</p>
                <ul>
                    @foreach ($chapters as $chapter)
                        <li>
                            <a href="{{ UserManual::chapterUrl($chapter->slug) }}" wire:navigate
                               @class(['pos-manual-toc-link', 'is-active' => $current?->slug === $chapter->slug])>
                                <x-filament::icon :icon="$chapter->icon" class="pos-manual-toc-icon" />
                                <span>{{ $chapter->title }}</span>
                            </a>

                            @if ($current?->slug === $chapter->slug && $rendered['sections'] !== [])
                                <ul class="pos-manual-toc-sections">
                                    @foreach ($rendered['sections'] as $section)
                                        <li><a href="#{{ $section['id'] }}">{{ $section['title'] }}</a></li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </nav>

        <div class="pos-manual-main">
            @if ($current === null)
                {{-- Manual home: a welcome band and a card for each chapter. --}}
                <section class="pos-manual-hero">
                    <div class="pos-manual-hero-icon">
                        <x-filament::icon icon="heroicon-o-book-open" />
                    </div>
                    <div>
                        <p class="pos-manual-eyebrow">{{ $businessName }}</p>
                        <h2 class="pos-manual-hero-title">User manual</h2>
                        <p class="pos-manual-hero-text">
                            How to set up and use the POS and the admin portal, step by step, with the real screens.
                            Pick a chapter below, or use the contents on the left. Each chapter has a Print button.
                        </p>
                    </div>
                </section>

                @foreach ($parts as $part => $chapters)
                    <section class="pos-manual-part">
                        <h3 class="pos-manual-part-title">{{ $part }}</h3>
                        <div class="pos-manual-cards">
                            @foreach ($chapters as $chapter)
                                <a href="{{ UserManual::chapterUrl($chapter->slug) }}" wire:navigate class="pos-manual-card">
                                    <span class="pos-manual-card-icon">
                                        <x-filament::icon :icon="$chapter->icon" />
                                    </span>
                                    <span class="pos-manual-card-body">
                                        <span class="pos-manual-card-title">{{ $chapter->title }}</span>
                                        <span class="pos-manual-card-text">{{ $chapter->summary }}</span>
                                        @if ($chapter->roles !== [])
                                            <span class="pos-manual-card-roles">For {{ $roleNames($chapter->roles) }}</span>
                                        @endif
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endforeach

                @if ($parts === [])
                    <x-filament::empty-state heading="No chapters yet" icon="heroicon-o-book-open" />
                @endif
            @else
                <article class="pos-manual-article">
                    <header class="pos-manual-article-head">
                        <span class="pos-manual-card-icon pos-manual-article-icon">
                            <x-filament::icon :icon="$current->icon" />
                        </span>
                        <div>
                            <p class="pos-manual-eyebrow">{{ $current->part }}</p>
                            <h2 class="pos-manual-article-title">{{ $current->title }}</h2>
                            <p class="pos-manual-article-summary">{{ $current->summary }}</p>
                            @if ($current->roles !== [])
                                <p class="pos-manual-article-meta">
                                    <x-filament::badge color="primary" icon="heroicon-o-user-group" size="sm">
                                        For {{ $roleNames($current->roles) }}
                                    </x-filament::badge>
                                </p>
                            @endif
                        </div>
                    </header>

                    @if (count($rendered['sections']) > 1)
                        <nav class="pos-manual-onpage" aria-label="On this page">
                            <span>On this page</span>
                            @foreach ($rendered['sections'] as $section)
                                <a href="#{{ $section['id'] }}">{{ $section['title'] }}</a>
                            @endforeach
                        </nav>
                    @endif

                    <div class="pos-manual-prose">
                        {!! $rendered['html'] !!}
                    </div>
                </article>

                <nav class="pos-manual-pager" aria-label="Previous and next chapter">
                    @if ($previous)
                        <a href="{{ UserManual::chapterUrl($previous->slug) }}" wire:navigate class="pos-manual-pager-link">
                            <span class="pos-manual-pager-label">
                                <x-filament::icon icon="heroicon-m-arrow-left" /> Previous
                            </span>
                            <span class="pos-manual-pager-title">{{ $previous->title }}</span>
                        </a>
                    @else
                        <span></span>
                    @endif

                    @if ($next)
                        <a href="{{ UserManual::chapterUrl($next->slug) }}" wire:navigate class="pos-manual-pager-link is-next">
                            <span class="pos-manual-pager-label">
                                Next <x-filament::icon icon="heroicon-m-arrow-right" />
                            </span>
                            <span class="pos-manual-pager-title">{{ $next->title }}</span>
                        </a>
                    @endif
                </nav>
            @endif
        </div>
    </div>
</x-filament-panels::page>
