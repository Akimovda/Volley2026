<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\UserTeam;
use App\Models\UserTeamMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserTeamController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');
        $teams = UserTeam::where('user_id', $user->id)
            ->with('members.user')
            ->orderByDesc('created_at')
            ->get();
        return view('user.teams.index', compact('teams'));
    }

    /** Создание команды заранее — из профиля, без привязки к турниру. */
    public function create(Request $request)
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');

        $team = new UserTeam(['direction' => 'classic']);
        $event = null;
        $validationErrors = [];
        $teamSizeError = null;

        return view('user.teams.edit', compact('team', 'event', 'validationErrors', 'teamSizeError'));
    }

    public function edit(Request $request, UserTeam $team)
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');
        if ((int)$team->user_id !== (int)$user->id) abort(403);
        $team->load('members.user');
        $eventId = (int)$request->query('event_id', 0);
        $event = $eventId ? Event::with(['gameSettings', 'tournamentSetting'])->find($eventId) : null;
        $validationErrors = session('team_validation_errors', []);
        $teamSizeError = session('team_size_error');
        return view('user.teams.edit', compact('team', 'event', 'validationErrors', 'teamSizeError'));
    }

    /**
     * Основному игроку (в т.ч. капитану, если он не запасной) в классике обязательно амплуа; запасным — по желанию.
     * Для пляжа амплуа в форме не выбирается. Возвращает текст ошибки или null.
     */
    private function missingPositionsError(array $data, int $ownerId): ?string
    {
        if (($data['direction'] ?? '') !== 'classic') {
            return null;
        }
        $missing = [];
        foreach (($data['members'] ?? []) as $m) {
            $isOwner = (int) $m['user_id'] === $ownerId;
            $reserve = $isOwner ? !empty($m['is_reserve']) : (($m['role_code'] ?? 'player') === 'reserve');
            if (!$reserve && empty($m['position_code'])) {
                $u = \App\Models\User::find((int) $m['user_id']);
                $missing[] = trim(($u?->last_name ?? '') . ' ' . ($u?->first_name ?? '')) ?: ($u?->name ?? ('#' . $m['user_id']));
            }
        }

        return $missing ? 'Основным игрокам нужно выбрать амплуа: ' . implode(', ', $missing) . '. (Запасным амплуа указывать не обязательно.)' : null;
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');

        $data = $request->validate([
            'name'      => ['required', 'string', 'max:255'],
            'direction' => ['required', 'string', 'in:classic,beach'],
            'subtype'   => ['nullable', 'string', 'max:16'],
            'members'   => ['nullable', 'array', 'max:30'],
            'members.*.user_id'       => ['required', 'integer', 'exists:users,id'],
            'members.*.role_code'     => ['nullable', 'string', 'in:captain,player,reserve'],
            'members.*.is_reserve'    => ['nullable', 'boolean'],
            'members.*.position_code' => ['nullable', 'string', 'in:setter,outside,opposite,middle,libero,blocker,defender'],
        ]);

        if ($err = $this->missingPositionsError($data, (int) $user->id)) {
            return back()->withInput()->withErrors(['positions' => $err]);
        }

        DB::transaction(function () use ($user, $data) {
            $team = UserTeam::create([
                'user_id'   => $user->id,
                'name'      => $data['name'],
                'direction' => $data['direction'],
                'subtype'   => $data['subtype'] ?? null,
            ]);

            // Captain = owner (может быть и запасным: статус хранится отдельно от роли)
            $captainRow = collect($data['members'] ?? [])->first(fn ($m) => (int) $m['user_id'] === (int) $user->id);
            UserTeamMember::create([
                'user_team_id'  => $team->id,
                'user_id'       => $user->id,
                'role_code'     => 'captain',
                'position_code' => $captainRow['position_code'] ?? null,
                'is_reserve'    => (bool) ($captainRow['is_reserve'] ?? false),
            ]);

            foreach (($data['members'] ?? []) as $m) {
                if ((int)$m['user_id'] === (int)$user->id) continue; // skip captain duplicate
                UserTeamMember::firstOrCreate(
                    ['user_team_id' => $team->id, 'user_id' => (int)$m['user_id']],
                    [
                        'role_code'     => $m['role_code'] ?? 'player',
                        'position_code' => $m['position_code'] ?? null,
                        'is_reserve'    => ($m['role_code'] ?? 'player') === 'reserve',
                    ]
                );
            }
        });

        return redirect()->route('profile.dashboard')->with('status', __('Команда сохранена'));
    }

    public function update(Request $request, UserTeam $team)
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');
        if ((int)$team->user_id !== (int)$user->id) abort(403);

        $data = $request->validate([
            'name'      => ['required', 'string', 'max:255'],
            'direction' => ['required', 'string', 'in:classic,beach'],
            'subtype'   => ['nullable', 'string', 'max:16'],
            'members'   => ['nullable', 'array', 'max:30'],
            'members.*.user_id'       => ['required', 'integer', 'exists:users,id'],
            'members.*.role_code'     => ['nullable', 'string', 'in:captain,player,reserve'],
            'members.*.is_reserve'    => ['nullable', 'boolean'],
            'members.*.position_code' => ['nullable', 'string', 'in:setter,outside,opposite,middle,libero,blocker,defender'],
        ]);

        if ($err = $this->missingPositionsError($data, (int) $user->id)) {
            return back()->withInput()->withErrors(['positions' => $err]);
        }

        DB::transaction(function () use ($user, $team, $data) {
            $team->update([
                'name'      => $data['name'],
                'direction' => $data['direction'],
                'subtype'   => $data['subtype'] ?? $team->subtype,
            ]);

            // Rebuild members (keep captain)
            UserTeamMember::where('user_team_id', $team->id)
                ->where('user_id', '!=', $user->id)
                ->delete();

            foreach (($data['members'] ?? []) as $m) {
                if ((int)$m['user_id'] === (int)$user->id) continue;
                UserTeamMember::firstOrCreate(
                    ['user_team_id' => $team->id, 'user_id' => (int)$m['user_id']],
                    [
                        'role_code'     => $m['role_code'] ?? 'player',
                        'position_code' => $m['position_code'] ?? null,
                        'is_reserve'    => ($m['role_code'] ?? 'player') === 'reserve',
                    ]
                );
            }

            // Капитан: позиция (если указана) и статус «основной / запасной»
            if (!empty($data['members'])) {
                foreach ($data['members'] as $m) {
                    if ((int)$m['user_id'] === (int)$user->id) {
                        $upd = ['is_reserve' => (bool) ($m['is_reserve'] ?? false)];
                        if (!empty($m['position_code'])) {
                            $upd['position_code'] = $m['position_code'];
                        }
                        UserTeamMember::where('user_team_id', $team->id)
                            ->where('user_id', $user->id)
                            ->update($upd);
                    }
                }
            }
        });

        $returnTo = $request->input('return_to');
        if ($returnTo && str_starts_with($returnTo, '/')) {
            return redirect($returnTo)->with('status', __('Команда обновлена'));
        }
        return redirect()->route('profile.dashboard')->with('status', __('Команда обновлена'));
    }

    public function destroy(Request $request, UserTeam $team)
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');
        if ((int)$team->user_id !== (int)$user->id) abort(403);
        $team->delete();
        return back()->with('status', __('Команда удалена'));
    }
}
