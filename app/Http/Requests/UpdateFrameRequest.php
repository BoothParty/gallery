<?php

namespace App\Http\Requests;

use App\Enums\FrameCategory;
use App\Enums\FrameLayer;
use App\Enums\FrameOrientation;
use App\Enums\FrameVariant;
use App\Models\Frame;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One change made on the frames screen: only the fields sent are saved.
 */
class UpdateFrameRequest extends FormRequest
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
        /** @var Frame $frame */
        $frame = $this->route('frame');

        $slots = [];

        foreach (FrameLayer::cases() as $layer) {
            foreach (FrameVariant::cases() as $variant) {
                $slots["slots.{$layer->value}.{$variant->value}"] = [
                    'present', 'nullable', 'integer',
                    Rule::exists('frame_pages', 'id')->where('frame_id', $frame->id),
                ];
            }
        }

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            // One category at a time: two quick toggles land right whatever order the server takes them in.
            'add_category' => ['sometimes', 'prohibits:remove_category', Rule::enum(FrameCategory::class)],
            'remove_category' => ['sometimes', Rule::enum(FrameCategory::class)],
            'orientation' => ['sometimes', Rule::enum(FrameOrientation::class)],
            'hidden' => ['sometimes', 'boolean'],
            'slots' => ['sometimes', 'array:background,overlay'],
            ...($this->has('slots') ? $slots : []),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $slots = $this->input('slots');

                if (! is_array($slots) || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $shared = array_intersect(array_filter($slots['background']), array_filter($slots['overlay']));

                if ($shared !== []) {
                    $validator->errors()->add('slots', 'A page cannot be both a background and an overlay.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'slots.*.*.exists' => 'This page is not part of the frame.',
        ];
    }
}
