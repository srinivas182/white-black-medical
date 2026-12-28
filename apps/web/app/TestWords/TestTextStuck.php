<?php

declare(strict_types=1);

namespace App\TestWords;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody did not understand these words. Without a name and without a centre.
 *
 * @property string $id
 * @property string $text_key
 * @property string $mark
 * @property string $lang
 * @property string $why
 * @property string $print
 * @property Carbon $created_at
 */
final class TestTextStuck extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $table = 'test_text_stucks';

    protected $fillable = ['text_key', 'mark', 'lang', 'why', 'print'];
}
