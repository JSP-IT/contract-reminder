<?php

namespace App\Tasks;

/** Where the person can send a task: every configured app's answer, and whether they must sign in again first. */
final readonly class TaskTargets
{
    /** @param list<TaskSource> $sources */
    public function __construct(public bool $signIn, public array $sources = []) {}

    /** @return list<TaskSource> The apps that take a task from the person. */
    public function usable(): array
    {
        return array_values(array_filter($this->sources, fn (TaskSource $source) => $source->usable()));
    }

    /** @return list<TaskSource> The apps that could not be asked right now. */
    public function unreachable(): array
    {
        return array_values(array_filter($this->sources, fn (TaskSource $source) => $source->state === SuiteTasks::UNREACHABLE));
    }
}
