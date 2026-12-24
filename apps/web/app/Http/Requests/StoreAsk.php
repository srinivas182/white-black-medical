<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What somebody looks for in the store. */
final class StoreAsk extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['find' => ['nullable', 'string', 'max:200'], 'group' => ['nullable', 'string', 'max:20'], 'vendor' => ['nullable', 'uuid'], 'sort' => ['nullable', Rule::in(['new', 'low', 'high', 'name'])], 'page' => ['nullable', 'integer', 'between:1,500']];
    }

    /** @return array{find: string, group: ?string, vendor: ?string, here: bool, sort: ?string, page: int} */
    public function asked(): array
    {
        $text = fn (string $key): ?string => $this->string($key)->toString() ?: null;

        return ['find' => $text('find') ?? '', 'group' => $text('group'), 'vendor' => $text('vendor'), 'here' => $this->boolean('here'), 'sort' => $text('sort'), 'page' => $this->integer('page', 1)];
    }
}
