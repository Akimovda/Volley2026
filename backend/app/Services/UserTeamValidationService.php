<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\UserTeam;
use Illuminate\Support\Carbon;

class UserTeamValidationService
{
    /**
     * Validate team members against event requirements.
     * Returns array of ['user_id' => int, 'name' => string, 'issues' => string[]]
     * Empty array = all OK.
     */
    public function validateForEvent(UserTeam $team, Event $event, ?EventOccurrence $occurrence = null): array
    {
        $event->loadMissing('gameSettings');
        $team->load('members.user');

        $gs = $event->gameSettings;
        $direction = (string)($event->direction ?? 'classic');

        // Age policy
        $agePolicy = (string)($occurrence?->age_policy ?? $event->age_policy ?? 'adult');

        // Level requirements
        [$levelMin, $levelMax] = \App\Services\RatingRangeService::bounds($occurrence, $event, 'classic');
        [$beachMin, $beachMax] = \App\Services\RatingRangeService::bounds($occurrence, $event, 'beach');

        // Gender policy
        $genderPolicy = (string)($gs?->gender_policy ?? 'mixed_open');

        $errors = [];

        foreach ($team->members as $member) {
            $user = $member->user;
            if (!$user) continue;
            $issues = [];

            // Profile completeness
            if (empty($user->first_name) || empty($user->last_name)) {
                $issues[] = 'не заполнено имя/фамилия';
            }

            // Age policy
            if ($agePolicy === 'child' && $user->birth_date) {
                $age = Carbon::parse($user->birth_date)->age;
                if ($age >= 18) $issues[] = 'возраст не соответствует (мероприятие для детей)';
            } elseif ($agePolicy === 'adult' && $user->birth_date) {
                $age = Carbon::parse($user->birth_date)->age;
                if ($age < 18) {
                    $minor = app(\App\Services\MinorsAccessService::class)->evaluate($user, $event, $occurrence, false);
                    if ($minor['status'] === \App\Services\MinorsAccessService::STRICT) {
                        $issues[] = 'возраст не соответствует (мероприятие для взрослых, нужно 18+)';
                    } elseif ($minor['status'] !== \App\Services\MinorsAccessService::PASS) {
                        $issues[] = __('levelscheme.minor_team_wait');
                    }
                }
            }

            // Level check (рейтинг по диапазону мероприятия)
            foreach (['classic' => [$levelMin, $levelMax, 'классики'], 'beach' => [$beachMin, $beachMax, 'пляжа']] as $dirKey => [$rMin, $rMax, $rTitle]) {
                if ($direction !== $dirKey) {
                    continue;
                }
                $st = \App\Services\RatingRangeService::check($user, $dirKey, $rMin, $rMax);
                $now = \App\Services\PlayerRatingService::effectiveRating($user, $dirKey);
                $nowTxt = $now === null ? '' : number_format($now, 2, '.', '');
                if ($st === \App\Services\RatingRangeService::TOO_LOW) {
                    $issues[] = "рейтинг {$rTitle} ({$nowTxt}) ниже минимума ({$rMin})";
                } elseif ($st === \App\Services\RatingRangeService::TOO_HIGH) {
                    $issues[] = "рейтинг {$rTitle} ({$nowTxt}) выше максимума ({$rMax})";
                } elseif ($st === \App\Services\RatingRangeService::PENDING) {
                    $issues[] = \App\Services\RatingRangeService::pendingMessage($user, $dirKey, $rMin, $rMax);
                }
            }

            // Gender policy
            $gender = (string)($user->gender ?? '');
            if ($genderPolicy === 'only_male' && $gender === 'female') {
                $issues[] = 'только мужской состав';
            }
            if ($genderPolicy === 'only_female' && $gender === 'male') {
                $issues[] = 'только женский состав';
            }

            if ($issues) {
                $name = trim(($user->last_name ?? '') . ' ' . ($user->first_name ?? ''));
                if (!$name) $name = $user->name ?? ('User #' . $user->id);
                $errors[] = ['user_id' => (int)$user->id, 'name' => $name, 'issues' => $issues];
            }
        }

        return $errors;
    }

    /**
     * Check if total member count exceeds tournament limits.
     * Returns null if OK, or error string if exceeded.
     */
    public function checkTeamSize(UserTeam $team, Event $event): ?string
    {
        $event->loadMissing('tournamentSetting');
        $settings = $event->tournamentSetting;
        if (!$settings) return null;

        $teamSizeMin = (int)($settings->team_size_min ?? 0);
        $reserveMax  = (int)($settings->reserve_players_max ?? 0);

        if ($teamSizeMin <= 0) return null;

        $maxTotal = $teamSizeMin + $reserveMax;
        $memberCount = $team->members()->count();

        if ($memberCount > $maxTotal) {
            return "Состав команды ({$memberCount} чел.) превышает лимит турнира: {$teamSizeMin} основных + {$reserveMax} запасных = {$maxTotal} максимум.";
        }

        return null;
    }
}
