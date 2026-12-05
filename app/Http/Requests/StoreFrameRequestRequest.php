<?php

namespace App\Http\Requests;

use App\Enums\FrameRequestMode;
use App\Models\Frame;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A request sent from the client's frames page. The frame chosen comes
 * alone; favourites come as a list; an idea of their own comes without
 * frames but with its description. Only frames the page shows are taken.
 */
class StoreFrameRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::enum(FrameRequestMode::class)],
            'frames' => [
                'exclude_if:mode,'.FrameRequestMode::Custom->value,
                'required',
                'array',
                'list',
                'max:100',
                Rule::when($this->input('mode') === FrameRequestMode::One->value, 'size:1'),
            ],
            'frames.*' => ['string', 'distinct'],
            'comment' => ['nullable', 'string', 'max:5000', 'required_if:mode,'.FrameRequestMode::Custom->value],
            'client_name' => ['required', 'string', 'max:255'],
            'client_email' => ['required', 'email', 'max:255'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $frames = $validator->safe()['frames'] ?? [];

                if ($frames !== [] && Frame::query()->visibleToClients()->whereIn('uuid', $frames)->count() !== count($frames)) {
                    $validator->errors()->add('frames', 'Un des cadres n’est plus proposé : rechargez la page.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'frames.required' => 'Ajoutez au moins un cadre.',
            'comment.required_if' => 'Décrivez votre idée de cadre.',
            'client_name.required' => 'Indiquez votre nom.',
            'client_email.required' => 'Indiquez un e-mail valide.',
            'client_email.email' => 'Indiquez un e-mail valide.',
        ];
    }

    /**
     * The ids of the frames sent, in the order they were listed.
     *
     * @return list<int>
     */
    public function frameIds(): array
    {
        $uuids = $this->validated('frames') ?? [];
        $ids = Frame::query()->whereIn('uuid', $uuids)->pluck('id', 'uuid');

        return array_map(fn (string $uuid): int => $ids[$uuid], $uuids);
    }
}
