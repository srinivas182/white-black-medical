<?php

declare(strict_types=1);

namespace App\Teaching;

/**
 * Lessons, answers and numbers from packages/domain/teach.json.
 *
 * @phpstan-type LessonLine array{key: string, version: int, title: string, minutes: int, needs: string, right: int, why: string, answers: list<string>}
 * @phpstan-type Course array{key: string, title: string, can: string, steps: list<LessonLine>}
 * @phpstan-type Article array{key: string, title: string, can: string, needs: string}
 */
final readonly class TeachRules
{
    /** @var list<Course> */
    public array $courses;

    /** @var list<Article> */
    public array $articles;

    /** @var array<string, int> */
    private array $numbers;

    public function __construct(string $file)
    {
        /** @var array{courses: list<Course>, articles: list<Article>, rules: array<string, int>} $book */
        $book = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->courses, $this->articles, $this->numbers] = [$book['courses'], $book['articles'], $book['rules']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
