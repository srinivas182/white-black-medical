<?php

declare(strict_types=1);

namespace App\TestWords;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A doctor said yes or no to exactly these words, or HQ took them back. The database lets nobody change it.
 *
 * @property string $id
 * @property string $text_key
 * @property string $mark
 * @property string $answer yes, no or back
 * @property ?string $words
 * @property string $name
 * @property ?string $number
 * @property ?string $reader_id
 * @property bool $test
 * @property Carbon $created_at
 */
final class TestTextRead extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'test_text_reads';

    protected $fillable = ['text_key', 'mark', 'answer', 'words', 'name', 'number', 'reader_id', 'test'];

    protected function casts(): array
    {
        return ['test' => 'boolean'];
    }
}
