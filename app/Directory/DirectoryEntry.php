<?php

namespace App\Directory;

/**
 * An organization in another suite app's directory (integration contract 1), such as a customer of Quotation
 * Calculator, checked and cleaned: plain text, missing details as empty strings, and an http or https address.
 */
final readonly class DirectoryEntry
{
    public function __construct(
        public string $id,
        public string $name,
        public string $businessId,
        public string $contactPerson,
        public string $email,
        public string $phone,
        public string $address,
        public string $url,
    ) {}

    /** The business ID, contact person, email address and phone number that there are, joined for a list. */
    public function meta(): string
    {
        return implode(' · ', array_filter([$this->businessId, $this->contactPerson, $this->email, $this->phone], fn (string $v) => $v !== ''));
    }
}
