<?php

namespace App\Http\Requests;

use App\Enums\FrameOptionKind;
use App\Models\Frame;
use App\Models\FrameOption;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The whole list of one kind, in the order to keep: existing values by id,
 * new ones without. Labels must be different, whatever their case. Events
 * may carry a line of help, themes the frame illustrating them. `base`
 * holds the ids of the list the dialog started from.
 */
class UpdateFrameOptionsRequest extends FormRequest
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
        /** @var FrameOptionKind $kind */
        $kind = $this->route('kind');
        $isColor = $kind === FrameOptionKind::Color;

        return [
            'options' => ['required', 'list', 'min:1'],
            'options.*' => ['array'],
            'options.*.id' => ['nullable', 'integer', 'distinct', Rule::exists(FrameOption::class, 'id')->where('kind', $kind)],
            'options.*.label' => ['required', 'string', 'max:60', $this->distinctLabel(...)],
            'options.*.hex' => $isColor
                ? ['required', 'string', 'regex:/^#[0-9a-f]{6}$/']
                : ['prohibited'],
            'options.*.help' => $kind === FrameOptionKind::Category ? ['nullable', 'string', 'max:120'] : ['prohibited'],
            'options.*.sample_frame' => $kind === FrameOptionKind::Theme ? ['bail', 'nullable', 'uuid', Rule::exists(Frame::class, 'uuid')] : ['prohibited'],
            'base' => ['present', 'list'],
            'base.*' => ['integer'],
        ];
    }

    /**
     * Refuse a label already used earlier in the list, compared in lowercase.
     */
    private function distinctLabel(string $attribute, mixed $value, Closure $fail): void
    {
        $index = (int) explode('.', $attribute)[1];
        $labels = array_map(
            fn (mixed $option) => is_array($option) && is_string($option['label'] ?? null) ? mb_strtolower(trim($option['label'])) : null,
            array_slice($this->input('options', []), 0, $index),
        );

        if (is_string($value) && in_array(mb_strtolower(trim($value)), $labels, true)) {
            $fail('This label is already in the list.');
        }
    }
}
