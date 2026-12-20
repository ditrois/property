<?php
namespace App\BuildSafe\Exports;
final class FixtureRumah123IssueBody implements \App\Contracts\Rumah123IssueBody
{
    public function build(\Illuminate\Support\Collection $properties, array $files, \DateTimeInterface $expiresAt): string
    {
        if (! app()->environment('testing') || $properties->contains(fn ($property) => ! str_starts_with((string) $property->title, 'Synthetic'))) {
            throw new \LogicException('Only synthetic export records can use this fixture.');
        }
        return json_encode(['fixture' => true, 'property_ids' => $properties->pluck('id')->all(), 'files' => $files,
            'expires_at' => $expiresAt->format(DATE_ATOM)], JSON_THROW_ON_ERROR);
    }
}
