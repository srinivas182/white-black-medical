<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Lab\LabMachine;
use App\Lab\LabResult;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Lab\MachineDesk;
use App\LabMachines\LinkDesk;
use App\LabMachines\MachineLink;
use App\LabMachines\MachineMessage;
use App\LabMachines\MachineReader;
use App\LabMachines\MachineSay;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;

/** Three made-up machines that send by themselves, on top of the made-up laboratory. No code of a real machine stands here. */
final readonly class DemoMachines
{
    public function __construct(private Updates $updates, private LinkDesk $links, private MachineReader $reader, private MachineDesk $machines) {}

    public function fill(Centre $centre, StaffMember $owner): void
    {
        $row = Update::query()->firstOrNew(['key' => LinkDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $tests = LabTest::query()->get()->keyBy('name');
        $machines = LabMachine::query()->get()->keyBy('name');
        $chemistry = $machines->firstOrFail(fn (LabMachine $m): bool => $m->name === 'Chemistry analyser');
        $blood = $machines->firstOrFail(fn (LabMachine $m): bool => $m->name === 'Blood cell counter');
        $urine = $this->machines->save(null, ['name' => 'Urine reader', 'hours' => 24, 'levels' => [['key' => null, 'name' => 'Urine control', 'unit' => '', 'low' => '4', 'high' => '6']], 'active' => true], $owner);
        $part = fn (string $test, int $i): string => ($tests->get($test)->parts ?? [])[$i]['key'] ?? '';
        $line = fn (string $code, string $test, int $i, string $unit): array => ['code' => $code, 'test' => (string) $tests->get($test)?->id, 'part' => $part($test, $i), 'unit' => $unit];
        $way = fn (string $way): array => ['way' => $way, 'sample_at' => 'OBR-3', 'columns' => $way === 'file' ? ['sample' => 'Tube', 'code' => 'Test', 'value' => 'Result', 'unit' => 'Unit', 'flag' => 'Sign'] : [], 'plain' => ['N', 'H', 'L'], 'quiet_hours' => 12];

        $a = $this->links->way($chemistry, $way('astm'), $owner);
        $this->links->codes($a, [$line('KA', 'Kidney and salts', 0, 'mmol/L'), $line('NA', 'Kidney and salts', 1, 'mmol/L'), $line('CR', 'Kidney and salts', 2, 'umol/L'), $line('GL', 'Sugar', 0, 'mmol/L')], [['sample' => 'QC-LOW', 'code' => 'KA', 'level' => $chemistry->levels[0]['key'], 'unit' => 'mmol/L'], ['sample' => 'QC-HIGH', 'code' => 'KA', 'level' => $chemistry->levels[1]['key'], 'unit' => 'mmol/L']], $owner);
        $b = $this->links->way($blood, $way('hl7'), $owner);
        $this->links->codes($b, [$line('HB', 'Blood count', 0, 'g/dL'), $line('WC', 'Blood count', 1, '10*9/L'), $line('PL', 'Blood count', 2, '10*9/L')], [['sample' => 'QC-BLOOD', 'code' => 'HB', 'level' => $blood->levels[0]['key'], 'unit' => 'g/dL']], $owner);
        $c = $this->links->way($urine, $way('file'), $owner);

        foreach ([$a, $b, $c] as $link) {
            $this->links->key($link, $owner);
            $link->update(['beat_at' => now(), 'last_at' => now()->subMinutes(6)]);
        }

        // Somebody has switched off the computer beside it.
        $c->update(['beat_at' => now()->subMinutes(134), 'last_at' => now()->subHours(3), 'queue' => 0]);
        $this->past($a);
        $code = fn (string $test, string $state, int $nr = 0): string => (string) LabWork::query()->with('sample')->where(['test_id' => $tests->get($test)?->id, 'state' => $state])->orderBy('came_at')->get()->get($nr)?->sample->code;
        $this->sent($a, $this->astm($code('Kidney and salts', 'todo'), [['KA', '4.3', 'mmol/L', 'N'], ['NA', '139', 'mmol/L', 'N'], ['CR', '71', 'umol/L', 'N']]), 7);
        $this->sent($a, $this->astm($code('Sugar', 'todo'), [['GL', '12.8', 'mmol/L', 'H !']]), 11);
        $this->sent($a, $this->astm($code('Sugar', 'typed'), [['GL', '9.6', 'mmol/L', 'H']]), 24);
        $this->sent($a, $this->astm('7KQ2', [['GL', '5.1', 'mmol/L', 'N']]), 16);
        $this->sent($b, $this->hl7('QC-BLOOD', [['HB', '12.1', 'g/dL', '']]), 5);
        $this->sent($b, $this->hl7($code('Blood count', 'todo'), [['HB', '10.9', 'g/dL', 'L'], ['WC', '6.2', '10*9/L', 'N'], ['PL', '244', '10*9/L', 'N'], ['XV', '9.1', 'fL', 'N']]), 4);
    }

    private function sent(MachineLink $link, string $text, int $minutes): void
    {
        $at = now()->subMinutes($minutes);
        $message = $this->message($link, $text, $at);
        $this->reader->read($message, $link);
        MachineSay::query()->where('message_id', $message->id)->update(['created_at' => $at]);
    }

    /** The results of the last days came from the machine as well, most of them. */
    private function past(MachineLink $link): void
    {
        $works = LabWork::query()->with('sample')->where(['machine_id' => $link->machine_id])->whereNotNull('released_id')->where('came_at', '<', now()->subDay())->orderBy('came_at')->orderBy('id')->get();

        foreach ($works as $i => $work) {
            // Before that, or when something did not fit, somebody typed.
            if ($i % 6 === 4) {
                continue;
            }

            $result = LabResult::query()->findOrFail($work->released_id);
            $v = $result->values[0];
            $at = $result->created_at->copy()->subMinutes(3 + $i % 9);
            $message = $this->message($link, $this->astm((string) $work->sample->code, [['GL', $v['value'], 'mmol/L', '']], $at), $at);
            $say = new MachineSay(['machine_id' => $link->machine_id, 'message_id' => $message->id, 'kind' => 'result', 'work_id' => $work->id, 'said' => ['sample' => (string) $work->sample->code, 'rows' => [['code' => 'GL', 'value' => $v['value'], 'unit' => 'mmol/L', 'flag' => '', 'words' => '', 'key' => $v['key'], 'name' => $v['name'], 'why' => '']]], 'reasons' => $i % 11 === 3 ? ['flag'] : [], 'state' => 'taken', 'result_id' => $result->id, 'changed' => false, 'done_by' => $result->typed_by, 'done_at' => $result->created_at]);
            $say->setAttribute('created_at', $at);
            $say->save();
        }
    }

    private function message(MachineLink $link, string $text, Carbon $at): MachineMessage
    {
        $message = new MachineMessage(['machine_id' => $link->machine_id, 'way' => $link->way, 'print' => hash('sha256', $text), 'said' => base64_encode($text), 'size' => strlen($text), 'cut' => false]);
        $message->setAttribute('created_at', $at);
        $message->save();

        return $message;
    }

    /** @param  list<array{string, string, string, string}>  $values */
    private function astm(string $tube, array $values, ?Carbon $at = null): string
    {
        return implode("\r", ['H|\^&|||Testalyser|||||||P|1|'.($at ?? now())->format('YmdHis'), 'P|1', "O|1|{$tube}||^^^ALL|R", ...array_map(fn (int $i): string => 'R|'.($i + 1)."|^^^{$values[$i][0]}|{$values[$i][1]}|{$values[$i][2]}||{$values[$i][3]}||F", array_keys($values)), 'L|1|N'])."\r";
    }

    /** @param  list<array{string, string, string, string}>  $values */
    private function hl7(string $tube, array $values): string
    {
        return implode("\r", ['MSH|^~\&|Testcounter|LAB|||'.now()->format('YmdHis').'||ORU^R01|1|P|2.5.1', 'PID|1', "OBR|1||{$tube}|ALL", ...array_map(fn (int $i): string => 'OBX|'.($i + 1)."|NM|{$values[$i][0]}||{$values[$i][1]}|{$values[$i][2]}||{$values[$i][3]}|||F", array_keys($values))])."\r";
    }
}
