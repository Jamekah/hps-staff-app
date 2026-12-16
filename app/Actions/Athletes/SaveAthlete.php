<?php

namespace App\Actions\Athletes;

use App\Enums\Gender;
use App\Models\Athlete;
use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Adds or corrects an athlete. HPS stores only what grading needs: a name and a gender. There
 * is no date of birth, so a NEW athlete needs an explicit "18 or over" confirmation, recorded
 * with who gave it and when — an under-18 would otherwise be graded on the adult tables with no
 * warning. The rules live here, not in the screen, so no caller can skip them.
 */
class SaveAthlete
{
    public const NAME_MAX = 150;

    public function __construct(private readonly AddMembership $addMembership)
    {
        //
    }

    /**
     * @param  array{full_name?: mixed, gender?: mixed, adult_confirmed?: mixed}  $input
     *
     * @throws AuthorizationException
     * @throws ValidationException when the name or gender is missing, or the 18-or-over box is not ticked
     */
    public function create(User $tester, array $input, ?Team $team = null): Athlete
    {
        Gate::forUser($tester)->authorize('create', Athlete::class);

        $data = $this->validate($input, requireAdult: true);

        return DB::transaction(function () use ($tester, $data, $team): Athlete {
            $athlete = new Athlete(['full_name' => $data['full_name'], 'gender' => $data['gender']]);
            $athlete->forceFill([
                'adult_confirmed_at' => now(),
                'adult_confirmed_by' => $tester->id,
                'created_by' => $tester->id,
            ])->save();

            if ($team !== null) {
                $this->addMembership->handle($tester, $team, $athlete);
            }

            return $athlete;
        });
    }

    /**
     * Corrects the name or gender. The 18-or-over confirmation is not asked again.
     *
     * @param  array{full_name?: mixed, gender?: mixed}  $input
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function update(User $tester, Athlete $athlete, array $input): Athlete
    {
        Gate::forUser($tester)->authorize('update', $athlete);

        $data = $this->validate($input, requireAdult: false);

        $athlete->update(['full_name' => $data['full_name'], 'gender' => $data['gender']]);

        return $athlete;
    }

    /**
     * Collapses runs of whitespace and trims, so "Holly  Kila " and "Holly Kila" are one name.
     */
    public static function normaliseName(mixed $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $name));
    }

    /**
     * @return array{full_name: string, gender: string}
     */
    private function validate(array $input, bool $requireAdult): array
    {
        $input['full_name'] = self::normaliseName($input['full_name'] ?? '');

        $rules = [
            'full_name' => ['required', 'string', 'max:'.self::NAME_MAX],
            'gender' => ['required', Rule::enum(Gender::class)],
        ];

        if ($requireAdult) {
            $rules['adult_confirmed'] = ['accepted'];
        }

        $validated = Validator::make($input, $rules, [
            'full_name.required' => __('Enter the athlete\'s name.'),
            'gender.required' => __('Choose a gender. Grading depends on it.'),
            'gender.enum' => __('Choose a gender. Grading depends on it.'),
            'adult_confirmed.accepted' => __('Confirm the athlete is 18 or over. HPS tests adults only.'),
        ])->validate();

        return ['full_name' => $validated['full_name'], 'gender' => $validated['gender']];
    }
}
