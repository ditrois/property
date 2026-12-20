<?php
namespace App\Contracts;
interface Rumah123IssueBody
{
    public function build(\Illuminate\Support\Collection $properties, array $files, \DateTimeInterface $expiresAt): string;
}
