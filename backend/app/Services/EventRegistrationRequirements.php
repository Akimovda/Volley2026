<?php

namespace App\Services;

use App\Models\Event;
use App\Models\User;

class EventRegistrationRequirements
{
    public function missing(User $user, Event $event): array
    {
        $missing = [];

        if ($event->requires_personal_data) {
            $missing = array_merge($missing, $this->missingPersonalData($user));
        }

        if (RatingRangeService::hasLimit($event->classic_rating_min, $event->classic_rating_max) && is_null($user->classic_level)) {
            $missing[] = 'classic_level';
        }

        if (RatingRangeService::hasLimit($event->beach_rating_min, $event->beach_rating_max) && is_null($user->beach_level)) {
            $missing[] = 'beach_level';
        }

        return array_values(array_unique($missing));
    }

    public function ensureEligible(User $user, Event $event): void
    {
        // приглашение организатора/помощника/тренера с допуском в обход диапазона рейтинга
        if (InviteAdmissionService::hasForEvent($user, $event)) {
            return;
        }
        foreach (['classic' => 'классике', 'beach' => 'пляже'] as $d => $title) {
            [$min, $max] = RatingRangeService::bounds(null, $event, $d);
            $st = RatingRangeService::check($user, $d, $min, $max);
            if ($st === RatingRangeService::TOO_LOW) {
                abort(403, __("Ваш рейтинг в {$title} ниже требуемого."));
            }
            if ($st === RatingRangeService::TOO_HIGH) {
                abort(403, __("Ваш рейтинг в {$title} выше допустимого."));
            }
            if ($st === RatingRangeService::PENDING) {
                abort(403, RatingRangeService::pendingMessage($user, $d, $min, $max));
            }
        }
    }

    private function missingPersonalData(User $user): array
    {
        $missing = [];

        if (empty($user->last_name) || empty($user->first_name)) {
            $missing[] = 'full_name';
        }

        if (empty($user->patronymic)) {
            $missing[] = 'patronymic';
        }

        if (empty($user->phone)) {
            $missing[] = 'phone';
        }

        if (empty($user->city_id)) {
            $missing[] = 'city';
        }

        if (empty($user->birth_date)) {
            $missing[] = 'birth_date';
        }

        return $missing;
    }
}
