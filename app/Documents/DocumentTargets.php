<?php

namespace App\Documents;

use App\Tasks\SuiteTasks;

/**
 * Where the person can add a document in the app that tracks documents (GET /api/suite/documents/targets): its
 * categories, or why it could not be asked (one of the states of App\Tasks\SuiteTasks).
 */
final readonly class DocumentTargets
{
    /** @param list<array{id: string, title: string, detail: string}> $targets */
    public function __construct(public string $state, public string $name, public array $targets = []) {}

    public function usable(): bool
    {
        return $this->state === SuiteTasks::OK && $this->targets !== [];
    }
}
