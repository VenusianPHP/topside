<?php

/**
 * Minimal domain stubs so Stargazer's reference templates can be instantiated and
 * mounted on topside's recording test bridge in Gate G2 without Stargazer's app/.
 */

namespace {
    if (!function_exists('sg_color')) {
        function sg_color(string $name): string
        {
            return match ($name) {
                'page' => '#1C1C1E',
                'sidebar' => '#242426',
                'accent' => '#0A84FF',
                default => '#2C2C2E',
            };
        }
    }

    if (!function_exists('sg_icon')) {
        function sg_icon(string $name): string
        {
            return $name;
        }
    }

    if (!function_exists('sg_icon_file')) {
        function sg_icon_file(string $name): string
        {
            return "/icons/{$name}.png";
        }
    }
}

namespace App\Apod {
    use DateTimeImmutable;

    if (!trait_exists(TellsStories::class)) {
        trait TellsStories
        {
            public \App\Drawers\DrawerStack $drawers;
            public function openStory(string $date): void {}
            public function closeStory(): void {}
            public function stepStory(int $by): void {}
            public function zoomTo(int $zoom): void {}
            public function like(): void {}
            public function download(): void {}
            public function writeNotes(string $notes): void {}
            public function offline(string $path): bool { return false; }
        }
    }

    if (!class_exists(ApodMarks::class)) {
        class ApodMarks
        {
            public static array $ORDERS = ['newest' => 'Newest', 'oldest' => 'Oldest'];
            public function discoveredCount(): int { return 12; }
            public function dayCount(DateTimeImmutable $today): int { return 1000; }
            public function favorites(string $order): array { return []; }
            public function discovered(): array { return []; }
        }
    }

    if (!class_exists(ApodCatalog::class)) {
        class ApodCatalog
        {
            public static string $FIRST_DAY = '1995-06-16';
            public static function make(): self { return new self(); }
            public function today(): DateTimeImmutable { return new DateTimeImmutable('2026-12-11'); }
            public function monthTitle(string $ym): string { return 'December 2026'; }
            public function latestDay(): ?object { return null; }
            public function between(string $from, string $to, callable $cb): void {}
            public function cards(array $days, callable $cb): void {}
            public function recent(int $n, callable $cb): void {}
            public function story(string $date, callable $cb): void {}
        }
    }

    if (!class_exists(StoryDay::class)) {
        class StoryDay
        {
            public function __construct(
                public string $date = '2026-12-11',
                public string $dateline = 'December 11, 2026',
                public string $explanation = 'A deep space view.',
                public string $kind = 'video',
                public ?string $image = null,
                public ?string $player = null,
                public ?string $video = '/tmp/demo.mp4',
                public ?string $article = 'https://apod.nasa.gov',
                public ?string $credit = 'NASA',
                public string $creditLabel = 'Credit:',
                public bool $liked = false,
                public string $notes = '',
                public ?int $pixelWidth = 1280,
                public ?int $pixelHeight = 720,
            ) {}
            public function lead(): string { return 'Lead.'; }
            public function playerPage(): string { return '<html></html>'; }
        }
    }

    if (!class_exists(CardDay::class)) {
        class CardDay {}
    }
}

namespace App\Library {
    if (!trait_exists(ShowsLibraryItems::class)) {
        trait ShowsLibraryItems
        {
            public \App\Drawers\DrawerStack $drawers;
            public function openItem(string $id): void {}
            public function closeDrawer(): void {}
            public function zoomTo(int $zoom): void {}
            public function like(): void {}
            public function saveItem(): void {}
            public function download(): void {}
            public function writeNotes(string $notes): void {}
            public function writeTag(string $tag): void {}
            public function showDetails(): void {}
        }
    }

    if (!class_exists(Marks::class)) {
        class Marks
        {
            public static array $FILTERS = ['saved' => 'Saved', 'favorites' => 'Favorites'];
            public static array $ORDERS = ['newest' => 'Newest', 'oldest' => 'Oldest'];
            public function items(string $filter, string $order, ?string $kind = null): array { return []; }
            public function kept(string $filter, mixed $type, string $order): array { return []; }
            public function of(array $ids): array { return []; }
            public function tags(): array { return []; }
        }
    }

    if (!class_exists(MediaLibrary::class)) {
        class MediaLibrary
        {
            public static int $PAGE_SIZE = 100;
            public static function make(): self { return new self(); }
            public function search(string $q, mixed $kind, int $page, callable $cb): void {}
            public function item(string $id, callable $cb): void {}
            public function thumbs(array $items, callable $cb): void {}
            public function previews(array $items, callable $cb): void {}
            public function previewOnDisk(LibraryItem $item): ?string { return null; }
        }
    }

    if (!class_exists(LibraryItem::class)) {
        class LibraryItem {}
    }
}

namespace App\Drawers {
    if (!class_exists(DrawerStack::class)) {
        class DrawerStack
        {
            public static float $IN_SECONDS = 0.25;
            public static float $OUT_SECONDS = 0.2;
            public function all(): array { return []; }
        }
    }
}

namespace App\Discover {
    if (!class_exists(HeroSlide::class)) {
        class HeroSlide {}
    }
}

namespace App\Network {
    if (!class_exists(Connection::class)) {
        class Connection
        {
            public static function online(): bool { return true; }
        }
    }
}

namespace App\Settings {
    if (!class_exists(Timezone::class)) {
        class Timezone
        {
            public static function current(): string { return 'America/New_York'; }
            public static function describe(): string { return 'US Eastern'; }
            public static function search(string $q): array { return ['America/New_York']; }
            public static function store(string $tz): void {}
        }
    }

    if (!class_exists(NasaKey::class)) {
        class NasaKey
        {
            public static function current(): string { return 'DEMO_KEY'; }
            public static function isDemo(): bool { return true; }
            public static function hint(): ?string { return null; }
            public static function masked(): string { return 'DEMO_KEY'; }
            public static function store(string $k): void {}
            public static function clear(): void {}
        }
    }

    if (!class_exists(Credits::class)) {
        class Credits
        {
            public static function vendors(): array { return []; }
            public static function describe(array $packages): string { return implode(', ', $packages); }
        }
    }
}

namespace App\Toast {
    if (!class_exists(Toaster::class)) {
        class Toaster
        {
            public function current(): ?array { return null; }
            public function show(string $message, string $kind = 'info'): void {}
            public function listen(callable $cb): void {}
            public function shownBy(mixed $target): void {}
            public function message(): ?string { return null; }
            public function kind(): string { return 'info'; }
            public function dismiss(): void {}
        }
    }
}
