<?php

declare(strict_types=1);

use App\Tenancy\CentreContext;
use App\Tenancy\CentreSeparation;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 | Needs PostgreSQL with the two users from database/setup/roles.sql.
 | The release check in GitHub Actions always runs these tests.
 */

function owner(): Connection
{
    return DB::connection('pgsql_owner');
}

function appDb(): Connection
{
    return DB::connection('pgsql');
}

beforeEach(function (): void {
    if (! env('SEPARATION_DB')) {
        $this->markTestSkipped('Set SEPARATION_DB to run the separation tests on PostgreSQL.');
    }

    config([
        'database.connections.pgsql.database' => env('SEPARATION_DB'),
        'database.connections.pgsql_owner.database' => env('SEPARATION_DB'),
    ]);

    owner()->statement('drop table if exists probe_records');
    owner()->statement('create table probe_records (id bigserial primary key, centre_id uuid not null, note text not null)');
    (new CentreSeparation(owner()))->protect('probe_records');

    $this->context = new CentreContext(appDb());
    $this->sunrise = (string) Str::uuid();
    $this->hillside = (string) Str::uuid();

    foreach ([$this->sunrise => 'Sunrise note', $this->hillside => 'Hillside note'] as $centre => $note) {
        $this->context->run($centre, fn () => appDb()->table('probe_records')->insert(['centre_id' => $centre, 'note' => $note]));
    }
});

afterEach(function (): void {
    if (env('SEPARATION_DB')) {
        owner()->statement('drop table if exists probe_records');
    }
});

it('shows a centre only its own records, even without a filter in the query', function (): void {
    $notes = $this->context->run($this->sunrise, fn () => appDb()->table('probe_records')->pluck('note')->all());

    expect($notes)->toBe(['Sunrise note']);
});

it('shows nothing when no centre is set', function (): void {
    expect(appDb()->table('probe_records')->count())->toBe(0);
});

it('shows nothing when asked for the other centre by its ID', function (): void {
    $count = $this->context->run($this->sunrise, fn () => appDb()->table('probe_records')->where('centre_id', $this->hillside)->count());

    expect($count)->toBe(0);
});

it('does not change or delete the records of another centre', function (): void {
    $changed = $this->context->run($this->sunrise, fn () => appDb()->table('probe_records')->where('note', 'Hillside note')->update(['note' => 'changed']));
    $deleted = $this->context->run($this->sunrise, fn () => appDb()->table('probe_records')->where('note', 'Hillside note')->delete());

    expect([$changed, $deleted])->toBe([0, 0]);
});

it('refuses to write a record for another centre', function (): void {
    $this->context->run($this->sunrise, fn () => appDb()->table('probe_records')->insert(['centre_id' => $this->hillside, 'note' => 'wrong']));
})->throws(QueryException::class, 'row-level security');

it('refuses to move a record to another centre', function (): void {
    $this->context->run($this->sunrise, fn () => appDb()->table('probe_records')->update(['centre_id' => $this->hillside]));
})->throws(QueryException::class, 'row-level security');

it('forgets the centre after the work, also after a failure', function (): void {
    try {
        $this->context->run($this->sunrise, fn () => throw new RuntimeException('stop'));
    } catch (RuntimeException) {
    }

    expect($this->context->currentCentreId())->toBeNull()
        ->and(appDb()->table('probe_records')->count())->toBe(0);
});

it('does not let work switch to another centre', function (): void {
    $this->context->run($this->sunrise, fn () => $this->context->run($this->hillside, fn () => null));
})->throws(LogicException::class);

it('holds for the owner of the table too', function (): void {
    expect(owner()->table('probe_records')->count())->toBe(0);
});

it('finds no problem when every centre table is protected', function (): void {
    expect((new CentreSeparation(appDb()))->problems())->toBe([]);
});

it('finds a table that somebody forgot to protect', function (): void {
    owner()->statement('drop table if exists probe_forgotten');
    owner()->statement('create table probe_forgotten (id bigserial primary key, centre_id uuid not null)');

    $problems = (new CentreSeparation(appDb()))->problems();
    owner()->statement('drop table probe_forgotten');

    expect($problems)->toHaveCount(1)->and($problems[0])->toContain('probe_forgotten');
});

it('finds a second rule that would open the table again', function (): void {
    owner()->statement('create policy open_door on probe_records using (true)');

    expect((new CentreSeparation(appDb()))->problems())->toHaveCount(1);
});
