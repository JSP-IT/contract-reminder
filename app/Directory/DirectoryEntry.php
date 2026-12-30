<?php

namespace App\Directory;

/**
 * A customer or a partner in another suite app's directory (integration contract 1), such as one of Customer Management,
 * checked and cleaned: plain text, missing details as empty strings, and an http or https address.
 */
final readonly class DirectoryEntry
{
    /** @param list<string> $mergedFrom The ids of the records that were merged into this one; asked for by one of them. */
    public function __construct(
        public string $id,
        public string $name,
        public string $businessId,
        public string $contactPerson,
        public string $email,
        public string $phone,
        public string $address,
        public string $url,
        public bool $archived = false,
        public array $mergedFrom = [],
    ) {}

    /** The business ID, contact person, email address and phone number that there are, joined for a list. */
    public function meta(): string
    {
        return implode(' · ', array_filter([$this->businessId, $this->contactPerson, $this->email, $this->phone], fn (string $v) => $v !== ''));
    }
}
