<?php

declare(strict_types=1);

namespace App\Look;

use Illuminate\Database\Eloquent\Model;

/**
 * One line per centre. Everybody may read it, only the centre itself can write it: the database refuses the rest.
 *
 * @property string $for_centre_id
 * @property ?string $name
 * @property ?string $message_name
 * @property ?string $colour
 * @property ?string $logo
 * @property ?string $logo_mark
 */
final class CentreLook extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'for_centre_id';

    protected $keyType = 'string';

    protected $fillable = ['for_centre_id', 'name', 'message_name', 'colour', 'logo', 'logo_mark'];
}
