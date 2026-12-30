<?php

namespace App\Http\Requests;

use App\Enums\FrameOptionKind;
use App\Enums\FrameOrientation;
use App\Models\FrameOption;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One change applied to the frames selected in the library: add or remove a
 * category, a colour or a theme, set the format, or hide or show them.
 */
class BulkUpdateFramesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Exactly one change: each field requires one of them and prohibits the
     * others. Categories, colours and themes are option ids of their kind.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $changes = [];

        foreach (FrameOptionKind::cases() as $kind) {
            $option = Rule::exists(FrameOption::class, 'id')->where('kind', $kind);
            $changes["add_{$kind->value}"] = ['integer', $option];
            $changes["remove_{$kind->value}"] = ['integer', $option];
        }

        $changes['orientation'] = [Rule::enum(FrameOrientation::class)];
        $changes['hidden'] = ['boolean'];

        $rules = [
            'frames' => ['required', 'array'],
            'frames.*' => ['bail', 'uuid', 'distinct', Rule::exists('frames', 'uuid')],
        ];

        foreach ($changes as $field => $fieldRules) {
            $others = implode(',', array_diff(array_keys($changes), [$field]));
            $rules[$field] = ["required_without_all:{$others}", "prohibits:{$others}", ...$fieldRules];
        }

        return $rules;
    }
}
