<?php

declare(strict_types=1);

namespace App\TestWords;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Words about one test, as they stood at one time. The database lets nobody change them.
 *
 * @property string $id
 * @property string $text_key
 * @property string $about
 * @property string $why
 * @property string $mark
 * @property string $by
 * @property ?string $reader_id
 * @property Carbon $created_at
 */
final class TestTextVersion extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'test_text_versions';

    protected $fillable = ['text_key', 'about', 'why', 'mark', 'by', 'reader_id'];
}
