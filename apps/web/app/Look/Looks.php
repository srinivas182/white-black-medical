<?php

declare(strict_types=1);

namespace App\Look;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Messages\PrivateWords;
use App\Refusal;

/** The own look of a centre. Every page and message asks here for the name. */
final class Looks
{
    /** @var array<string, Look> A list of visits asks for the same centre many times. */
    private array $known = [];

    public function __construct(private readonly ActivityLog $log, private readonly LogoMaker $logos, private readonly PrivateWords $words) {}

    public function of(Centre $centre): Look
    {
        return $this->known[$centre->id] ??= $this->read($centre);
    }

    private function read(Centre $centre): Look
    {
        // Without the picture itself: this runs on every page.
        $own = CentreLook::query()->find($centre->id, ['for_centre_id', 'name', 'message_name', 'colour', 'logo_mark']);

        return new Look($centre->name, $own?->name, $own?->message_name, $own?->colour, self::address($centre->id, $own?->logo_mark));
    }

    public static function address(string $centreId, ?string $mark): ?string
    {
        return $mark === null ? null : "/looks/{$centreId}/{$mark}.png";
    }

    public function save(Centre $centre, ?string $name, ?string $messageName, ?string $colour, StaffMember $by): void
    {
        $name = $name === $centre->name ? null : $name;

        if ($colour !== null && ! Colour::isReadable($colour)) {
            throw new Refusal('White words on this colour are hard to read. Choose a darker colour.');
        }

        if ($messageName !== null && ($found = $this->words->in($messageName)) !== null) {
            throw new Refusal("\"{$found}\" tells why somebody comes to you. Choose another name for messages.");
        }

        $before = $this->of($centre);
        CentreLook::query()->updateOrCreate(['for_centre_id' => $centre->id], ['name' => $name, 'message_name' => $messageName, 'colour' => $colour]);
        $this->known = [];
        $now = $this->of($centre);
        $what = array_keys(array_filter(['name' => $before->name() !== $now->name(), 'name in messages' => $before->messageName() !== $now->messageName(), 'colour' => $before->colour !== $now->colour]));

        if ($what !== []) {
            $this->log->centre($by, 'look.saved', ['what' => implode(', ', $what), 'name' => $now->name()]);
        }
    }

    public function saveLogo(Centre $centre, string $file, StaffMember $by): void
    {
        $picture = $this->logos->make($file);
        CentreLook::query()->updateOrCreate(['for_centre_id' => $centre->id], ['logo' => base64_encode($picture), 'logo_mark' => substr(hash('sha256', $picture), 0, 16)]);
        $this->known = [];
        $this->log->centre($by, 'look.logo');
    }

    public function removeLogo(Centre $centre, StaffMember $by): void
    {
        CentreLook::query()->whereKey($centre->id)->update(['logo' => null, 'logo_mark' => null]);
        $this->known = [];
        $this->log->centre($by, 'look.logo_off');
    }

    /** The name in messages when the registered name itself names an illness. */
    public function tellsTooMuch(Look $look): ?string
    {
        return $this->words->in($look->messageName());
    }
}
