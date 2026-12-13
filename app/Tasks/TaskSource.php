<?php

namespace App\Tasks;

/**
 * One app of SUITE_TASK_URLS in the "Send as a task" form: where a task can go there (its targets), or why it cannot
 * be asked. `app` is null when the app did not tell its id.
 */
final readonly class TaskSource
{
    /** @param list<array{id: string, title: string, detail: string}> $targets */
    public function __construct(
        public ?string $app,
        public string $name,
        public string $state,
        public array $targets = [],
    ) {}

    /** The person can send a task here: the app answered with at least one target. */
    public function usable(): bool
    {
        return $this->state === SuiteTasks::OK && $this->app !== null && $this->targets !== [];
    }
}
