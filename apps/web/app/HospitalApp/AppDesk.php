<?php

declare(strict_types=1);

namespace App\HospitalApp;

use App\Activity\ActivityLog;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/** HQ writes down what was made better, so that everybody can see if it helped. */
final readonly class AppDesk
{
    public function __construct(private AppRules $rules, private ActivityLog $log) {}

    public function change(string $id, string $key, string $words, HqMember $by): void
    {
        isset($this->rules->steps[$key]) || isset($this->rules->asks[$key]) || throw new Refusal('There is no such part.');

        // The same tap twice is one line.
        if (DB::table('hospital_app_changes')->insertOrIgnore(['id' => $id, 'key' => $key, 'words' => $words, 'by' => $by->name, 'created_at' => now()]) === 1) {
            $this->log->hq($by, 'hospital-app.change', ['part' => ($this->rules->steps[$key] ?? $this->rules->asks[$key])['title']]);
        }
    }
}
