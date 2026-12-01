<?php

namespace App\Domain\Admin\Actions\Khotab;

/**
 * What one «إضافة مادة» submission created (multi-author creation, 2026-11-25): the primary item, the independent
 * copies made for additional sheikhs, and — after the commit — which records did not get an archive.org image and how
 * many mirrors every material received.
 */
final class KhotabItemCreation
{
    /**
     * @param  array<int, int>  $copies  additional author id => new item id, in ascending author id
     * @param  array<int, list<string>>  $missingImages  item id => image kinds ('gif', 'frame') that could not be stored
     * @param  int  $mirrorsPerMaterial  mirrors written to every created material (Phase 4B), set after the commit
     */
    public function __construct(
        public readonly int $id,
        public readonly array $copies = [],
        public readonly array $missingImages = [],
        public readonly int $mirrorsPerMaterial = 0,
    ) {}

    /** The same result with the committed number of mirrors per material (D34). */
    public function withMirrors(int $perMaterial): self
    {
        return new self($this->id, $this->copies, $this->missingImages, max(0, $perMaterial));
    }

    /** Every mirror row the submission wrote: one per mirror per created material. */
    public function totalMirrors(): int
    {
        return $this->mirrorsPerMaterial * count($this->ids());
    }

    public function hasCopies(): bool
    {
        return $this->copies !== [];
    }

    /** @return list<int> every created item id, the primary first */
    public function ids(): array
    {
        return [$this->id, ...array_values($this->copies)];
    }
}
