<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TeamMemberDeletionService;
use Illuminate\Support\Facades\DB;
use Tests\Support\PgsqlTestCase;

/** Удаление аккаунта и составы турнирных команд: прошедшие / одобренные впереди / неподтверждённые. */
class TeamMemberDeletionTest extends PgsqlTestCase
{
    private int $seq = 0;

    /** @return array{team:int,event:int,occ:int,captain:User,player:User} */
    private function setUpTeam(string $status, int $startsInHours, string $memberStatus = 'confirmed'): array
    {
        $occ = $this->classic42(['starts_in_hours' => $startsInHours, 'title' => 'Турнир-тест']);
        $captain = $this->makeUser(['profile_completed_at' => now()]);
        $player = $this->makeUser(['profile_completed_at' => now()]);
        $tid = DB::table('event_teams')->insertGetId([
            'event_id' => $occ->event_id, 'occurrence_id' => $occ->id, 'captain_user_id' => $captain->id, 'name' => 'Команда' . ++$this->seq,
            'team_kind' => 'tournament', 'status' => $status, 'invite_code' => 'c' . $this->seq . bin2hex(random_bytes(4)),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([[$captain->id, 'captain', 'confirmed'], [$player->id, 'player', $memberStatus]] as [$uid, $role, $st]) {
            DB::table('event_team_members')->insert(['event_team_id' => $tid, 'user_id' => $uid, 'role_code' => $role,
                'confirmation_status' => $st, 'created_at' => now(), 'updated_at' => now()]);
        }

        return ['team' => $tid, 'event' => $occ->event_id, 'occ' => $occ->id, 'captain' => $captain, 'player' => $player];
    }

    private function notes(int $userId): \Illuminate\Support\Collection
    {
        return DB::table('user_notifications')->where('user_id', $userId)->where('type', 'team_member_deleted')->get();
    }

    public function test_past_event_keeps_row_with_mark_and_no_notifications(): void
    {
        $x = $this->setUpTeam('approved', -48);
        $res = app(TeamMemberDeletionService::class)->handle($x['player']->id, 'Иван Петров');
        $this->assertSame(1, $res['kept_past']);
        $row = DB::table('event_team_members')->where('event_team_id', $x['team'])->where('user_id', $x['player']->id)->first();
        $this->assertNotNull($row);
        $this->assertArrayHasKey('user_deleted_at', json_decode((string) $row->meta, true));
        $this->assertCount(0, $this->notes($x['captain']->id));
    }

    public function test_upcoming_approved_marks_and_notifies_captain_and_organizer(): void
    {
        $x = $this->setUpTeam('approved', 72);
        $res = app(TeamMemberDeletionService::class)->handle($x['player']->id, 'Иван Петров');
        $this->assertSame(1, $res['marked_upcoming']);
        $this->assertNotNull(DB::table('event_team_members')->where('event_team_id', $x['team'])->where('user_id', $x['player']->id)->first());
        $cap = $this->notes($x['captain']->id);
        $this->assertCount(1, $cap);
        $this->assertStringContainsString('Игрок Иван Петров удалил аккаунт и выбыл из состава команды', (string) $cap[0]->body);
        $this->assertStringContainsString('Нужна замена', (string) $cap[0]->body);
        $orgId = (int) DB::table('events')->where('id', $x['event'])->value('organizer_id');
        $org = $this->notes($orgId);
        $this->assertCount(1, $org);
        $this->assertStringContainsString('Команде нужна замена в составе', (string) $org[0]->body);
        $this->assertMatchesRegularExpression('/\(\d{2}\.\d{2}\)/', (string) $org[0]->body);
    }

    public function test_upcoming_approved_captain_deleted_notifies_only_organizer(): void
    {
        $x = $this->setUpTeam('approved', 72);
        app(TeamMemberDeletionService::class)->handle($x['captain']->id, 'Кап Капов');
        $orgId = (int) DB::table('events')->where('id', $x['event'])->value('organizer_id');
        $org = $this->notes($orgId);
        $this->assertCount(1, $org);
        $this->assertStringContainsString('Команде нужен новый капитан', (string) $org[0]->body);
        $this->assertCount(0, $this->notes($x['captain']->id));
    }

    public function test_draft_team_member_removed_and_captain_notified(): void
    {
        $x = $this->setUpTeam('draft', 72);
        $res = app(TeamMemberDeletionService::class)->handle($x['player']->id, 'Иван Петров');
        $this->assertSame(1, $res['removed']);
        $this->assertNull(DB::table('event_team_members')->where('event_team_id', $x['team'])->where('user_id', $x['player']->id)->first());
        $cap = $this->notes($x['captain']->id);
        $this->assertCount(1, $cap);
        $this->assertStringContainsString('больше не в составе команды', (string) $cap[0]->body);
    }

    public function test_unconfirmed_member_in_approved_team_removed(): void
    {
        $x = $this->setUpTeam('approved', 72, 'invited');
        $res = app(TeamMemberDeletionService::class)->handle($x['player']->id, 'Иван Петров');
        $this->assertSame(1, $res['removed']);
        $this->assertNull(DB::table('event_team_members')->where('event_team_id', $x['team'])->where('user_id', $x['player']->id)->first());
    }
}
