<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

$child = ['first_name' => 'Amo', 'last_name' => 'Khumalo', 'birth_date' => '2020-05-02', 'relation' => 'child'];

it('keeps a family under one number, and apart from other numbers', function () use ($child): void {
    at($this, '0821111111')->post('/me/people', [...$child, 'first_name' => 'Lerato', 'birth_date' => '1991-01-01', 'relation' => 'self'])->assertSessionHas('message.kind', 'done');
    $this->post('/me/people', $child);
    $this->get('/me')->assertInertia(fn (AssertableInertia $p) => $p->has('people', 2)->where('people.1.name', 'Amo Khumalo'));

    at($this, '0822222222')->get('/me')->assertInertia(fn (AssertableInertia $p) => $p->has('people', 0));
    expect(json_encode(DB::table('people')->get()))->not->toContain('Khumalo')->not->toContain('2020-');
});

it('stops the same person twice and a second "me"', function () use ($child): void {
    at($this, '0821111111')->post('/me/people', $child);
    $this->post('/me/people', [...$child, 'first_name' => 'AMO'])->assertSessionHas('message.kind', 'stopped');
    $this->post('/me/people', [...$child, 'first_name' => 'A', 'relation' => 'self']);
    $this->post('/me/people', [...$child, 'first_name' => 'B', 'relation' => 'self'])->assertSessionHas('message.kind', 'stopped');
});

it('asks for a birth date that can exist', function () use ($child): void {
    at($this, '0821111111')->post('/me/people', [...$child, 'birth_date' => now()->addDay()->format('Y-m-d')])->assertSessionHasErrors('birth_date');
});
