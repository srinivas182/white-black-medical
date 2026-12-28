<?php

declare(strict_types=1);

namespace App\TestWords;

/**
 * Our drafts of what common tests look at, from packages/domain/test-words.json. Written by us, read by no doctor.
 *
 * @phpstan-type Draft array{key: string, title: string, also: list<string>, group: string, about: string, why: string, source: string}
 */
final class TestWordRules
{
    /** @var ?array{read: string, sourceName: string, missing: list<string>, rules: array<string, int>, whys: array<string, string>, groups: array<string, string>, texts: list<Draft>} */
    private ?array $data = null;

    // Read when somebody asks: most pages never need it.
    public function __construct(private readonly string $file) {}

    /** @return array<string, Draft> By key */
    public function drafts(): array
    {
        return array_column($this->data()['texts'], null, 'key');
    }

    /** @return array<string, string> */
    public function groups(): array
    {
        return $this->data()['groups'];
    }

    /** @return array<string, string> Why somebody got stuck. Only these, so that nobody writes about an illness here */
    public function whys(): array
    {
        return $this->data()['whys'];
    }

    public function number(string $key): int
    {
        return $this->data()['rules'][$key];
    }

    public function read(): string
    {
        return $this->data()['read'];
    }

    public function sourceName(): string
    {
        return $this->data()['sourceName'];
    }

    /** @return list<string> Common tests that we have no words for */
    public function missing(): array
    {
        return $this->data()['missing'];
    }

    /** @return array{read: string, sourceName: string, missing: list<string>, rules: array<string, int>, whys: array<string, string>, groups: array<string, string>, texts: list<Draft>} */
    private function data(): array
    {
        if ($this->data === null) {
            /** @var array{read: string, sourceName: string, missing: list<string>, rules: array<string, int>, whys: array<string, string>, groups: array<string, string>, texts: list<Draft>} $found */
            $found = json_decode((string) file_get_contents($this->file), true, flags: JSON_THROW_ON_ERROR);
            $this->data = $found;
        }

        return $this->data;
    }
}
