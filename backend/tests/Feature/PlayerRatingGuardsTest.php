<?php

namespace Tests\Feature;

use App\Models\EventTeam;
use App\Models\EventTeamMember;
use App\Models\User;
use App\Services\PlayerRatingService as P;
use App\Services\TournamentTeamService;
use Tests\Support\PgsqlTestCase;

/**
 * Защита от «молчаливых» записей уровня/рейтинга и лимит суммы рейтинга турнира (выключен до этапа 3).
 */
class PlayerRatingGuardsTest extends PgsqlTestCase
{
    public function test_mass_assignment_of_levels_and_ratings_changes_nothing_but_service_does(): void
    {
        $u = $this->makeUser(['classic_level' => 3, 'beach_level' => 3]);
        $u = User::find($u->id);

        // массовая запись (fill/update/create-стиль) молча игнорирует защищённые поля
        $u->fill([
            'classic_level' => 8, 'beach_level' => 8,
            'classic_rating' => 6.5, 'beach_rating' => 6.5,
            'classic_rating_source' => 'self', 'classic_rating_confirmed_at' => now(), 'classic_rating_confirmed_by' => 1,
        ]);
        $u->save();
        $u = $u->fresh();
        $this->assertSame(3, (int) $u->classic_level, 'fill/update не меняют classic_level');
        $this->assertSame(3, (int) $u->beach_level);
        $this->assertNull($u->classic_rating);
        $this->assertNull($u->classic_rating_confirmed_at);

        $u->update(['classic_level' => 7, 'classic_rating' => 5.5]);
        $this->assertSame(3, (int) $u->fresh()->classic_level, 'update() не меняет classic_level');

        // сервис — меняет
        P::set($u->fresh(), 'classic', 6.0, 'organizer', $this->organizer());
        $this->assertSame(8, (int) $u->fresh()->classic_level);
        $this->assertSame('6.00', number_format((float) $u->fresh()->classic_rating, 2, '.', ''));
    }

    public function test_user_has_no_rating_attribute_and_tournament_rating_sum_limit_does_not_block(): void
    {
        $this->assertNull($this->makeUser()->rating, 'у User нет поля rating (колонки и accessor)');

        $occ = $this->makeGame('beach', ['format' => 'tournament']);
        $event = $occ->event;
        \DB::table('event_tournament_settings')->updateOrInsert(['event_id' => $event->id], [
            'max_rating_sum' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $cap = $this->makeUser(['beach_level' => 8]);
        $mate = $this->makeUser(['beach_level' => 8]);
        P::set($cap, 'beach', 6.5, 'self', $cap);
        P::set($mate, 'beach', 6.5, 'self', $mate);

        $team = EventTeam::query()->forceCreate([
            'event_id' => $event->id, 'occurrence_id' => $occ->id, 'captain_user_id' => $cap->id,
            'name' => 'Пара', 'team_kind' => 'beach_pair', 'status' => 'draft', 'invite_code' => 'T' . \Illuminate\Support\Str::random(8),
        ]);
        foreach ([[$cap, 'captain'], [$mate, 'player']] as $i => [$usr, $role]) {
            EventTeamMember::query()->forceCreate([
                'event_team_id' => $team->id, 'user_id' => $usr->id, 'team_role' => $role,
                'confirmation_status' => 'confirmed', 'position_order' => $i + 1,
            ]);
        }

        $res = app(TournamentTeamService::class)->checkRequirements($team->fresh());
        foreach ($res['issues'] as $issue) {
            $this->assertStringNotContainsString('Сумма рейтингов', $issue, 'лимит суммы рейтинга выключен до этапа 3');
        }
    }
}
