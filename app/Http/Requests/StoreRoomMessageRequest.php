<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRoomMessageRequest extends FormRequest
{
    public const MAX_BODY_LENGTH = 255;

    public const MAX_MENTIONS = 10;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ! $user->isGuest();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:'.self::MAX_BODY_LENGTH],
            'reply_to_id' => ['nullable', 'integer'],
            'mentions' => ['nullable', 'array', 'max:'.self::MAX_MENTIONS],
            'mentions.*' => ['integer'],
        ];
    }

    /**
     * @return list<int>
     */
    public function mentionedUserIds(): array
    {
        return collect($this->input('mentions', []))
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }
}
