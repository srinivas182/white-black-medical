<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Identity\HqMember;
use App\Refusal;
use App\Watch\CellTalk;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** The secret comes from the surroundings, never as a word of the command: those stand in the history of the server. */
#[Signature('cells:add {name} {title} {address}')]
#[Description('Write down another cell, with the secret in CELL_SECRET')]
final class AddCell extends Command
{
    public function handle(CellTalk $talk): int
    {
        [$name, $title, $address, $secret] = [(string) $this->argument('name'), trim((string) $this->argument('title')), (string) $this->argument('address'), (string) getenv('CELL_SECRET')];
        $by = HqMember::query()->orderBy('created_at')->orderBy('id')->first();

        // As on the page Cells: without a lock only on a computer for trying out.
        $https = app()->isProduction() ? 'https' : 'https?';

        if ($by === null || $title === '' || preg_match('/^[a-z0-9-]{2,30}$/', $name) !== 1 || preg_match("~^{$https}://[a-z0-9.-]+(:\\d{2,5})?$~", $address) !== 1 || preg_match('/^[0-9a-f]{64}$/', $secret) !== 1) {
            $this->components->error('It needs a short name, a title, an address with https, the secret in CELL_SECRET, and somebody of HQ.');

            return self::FAILURE;
        }

        try {
            $talk->add($name, $title, $address, $secret, $by);
        } catch (Refusal $no) {
            $this->components->error($no->getMessage());

            return self::FAILURE;
        }

        $this->components->info("{$name} is on the list.");

        return self::SUCCESS;
    }
}
