<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\BookAbbreviationEnum;
use App\Enums\VersionLanguageEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class VerseImageRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'passage' => ['required', 'string', 'max:20', 'regex:'.self::passagePattern()],
            'language' => ['required', 'string', Rule::enum(VersionLanguageEnum::class)],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('passage')) {
                    return;
                }

                preg_match(self::passagePattern(), $this->passage(), $matches);

                if (isset($matches['end']) && (int) $matches['end'] <= (int) $matches['start']) {
                    $validator->errors()->add('passage', 'The passage range must end after it starts.');
                }
            },
        ];
    }

    public function passage(): string
    {
        return $this->string('passage')->toString();
    }

    public function language(): VersionLanguageEnum
    {
        return VersionLanguageEnum::from($this->string('language')->toString());
    }

    private static function passagePattern(): string
    {
        $books = implode('|', array_map(
            fn (BookAbbreviationEnum $book): string => strtoupper($book->value),
            BookAbbreviationEnum::cases(),
        ));

        return '/^(?:'.$books.')\.[1-9]\d{0,2}\.(?<start>[1-9]\d{0,2})(?:-(?<end>[1-9]\d{0,2}))?$/';
    }
}
