<?php

declare(strict_types=1);

namespace App\BuildSafe;

use App\Models\Auction;
use LogicException;

/** This proof does not ship the private caption builder or use contact details. */
final class FixtureAuctionCaption
{
    public const PUBLISHED_DEADLINE_LEAD_DAYS = \App\Support\AuctionCataloguePresentation::PUBLISHED_DEADLINE_LEAD_DAYS;
    public const MARKETPLACE_TITLE_MAX_CHARS = \App\Support\AuctionCataloguePresentation::MARKETPLACE_TITLE_MAX_CHARS;

    public static function __callStatic(string $name, array $arguments): mixed
    {
        $pure = \App\Support\AuctionCataloguePresentation::class;
        if (! in_array($name, get_class_methods($pure), true)) {
            throw new LogicException('Unknown synthetic presentation method.');
        }

        return $pure::$name(...$arguments);
    }

    public static function overlayLines(Auction $lot, ?string $contact): array
    {
        return [self::caption($lot, $contact)];
    }

    public static function caption(Auction $lot, ?string $contact): string
    {
        if ($contact !== null || ! str_starts_with($lot->title, 'Synthetic Publish ')) {
            throw new LogicException('Only synthetic auction copy may be formatted.');
        }

        return $lot->title;
    }
}
