<?php

declare(strict_types=1);

namespace App\Funnels;

use App\Analytics\Privacy\NormalizePath;
use App\Goals\GoalDefinition;
use App\Modules\ModuleApi;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A checked funnel definition: a name and MIN_STEPS to MAX_STEPS ordered steps, each a page path or a named event
 * with an optional label. Built only from input through fromInput(), which applies the rules of the funnel form.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ACTIONS_SINCE}.
 */
final readonly class FunnelDefinition
{
    public const MIN_STEPS = 2;

    public const MAX_STEPS = 8;

    /** @param list<array{type: string, value: string, label?: string}> $steps */
    private function __construct(
        public string $name,
        public array $steps,
    ) {}

    /**
     * @param  array<string, mixed>  $input  name and steps, a list of {type: path|event, value, label?}.
     *
     * @throws ValidationException with the messages of the funnel form, on keys such as "steps.1.value".
     */
    public static function fromInput(array $input): self
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'steps' => ['required', 'array', 'list', 'min:'.self::MIN_STEPS, 'max:'.self::MAX_STEPS],
            'steps.*' => ['array:type,value,label'],
            'steps.*.type' => ['required', 'in:path,event'],
            'steps.*.value' => ['required', 'string', 'max:512'],
            'steps.*.label' => ['nullable', 'string', 'max:100'],
        ])->validate();

        $steps = [];
        foreach ($data['steps'] as $index => $step) {
            if ($step['type'] === 'path') {
                $step['value'] = app(NormalizePath::class)($step['value']);
            } elseif (! preg_match(GoalDefinition::EVENT_NAME, $step['value'])) {
                throw ValidationException::withMessages(['steps.'.$index.'.value' => GoalDefinition::EVENT_NAME_MESSAGE]);
            }
            $clean = ['type' => $step['type'], 'value' => $step['value']];
            if (! empty($step['label'])) {
                $clean['label'] = $step['label'];
            }
            $steps[] = $clean;
        }

        return new self(trim($data['name']), $steps);
    }

    /** The steps as stored in funnel_versions. */
    public function stepsJson(): string
    {
        return json_encode($this->steps, JSON_THROW_ON_ERROR);
    }
}
