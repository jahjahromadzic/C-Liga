<?php

namespace Tests\Feature\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\RegistrationStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\Enums\UserRole;
use App\League\EntryResult;
use App\League\TournamentApproval;
use App\League\TournamentSubmission;
use App\Models\GameMatch;
use App\Models\Season;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentGroup;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Builds small tournaments for tests: entries by name ("A", "B" …; a re-entry is "D*"),
 * played matches where the first entry wins, and byes.
 */
trait BuildsTournaments
{
    private Tournament $tournament;

    /** @var array<string, TournamentTeam> */
    private array $entries = [];

    private int $matchNo = 0;

    /**
     * Starts a new tournament in season 2027 (created once). Entries and match numbers
     * start again for every tournament; teams with the same name are the same team.
     */
    private function tournament(
        TournamentType $type = TournamentType::Regular,
        TournamentFormat $format = TournamentFormat::Knockout,
        TournamentStatus $status = TournamentStatus::Submitted,
    ): void {
        $season = Season::firstOrCreate(['year' => 2027], ['name' => 'C-Liga 2027', 'status' => 'active']);

        $this->tournament = Tournament::create([
            'season_id' => $season->id,
            'ordinal' => Tournament::query()->where('season_id', $season->id)->count() + 1,
            'type' => $type,
            'format' => $format,
            'name' => 'Test Cup',
            'location' => 'Cazin',
            'starts_on' => '2027-06-11',
            'ends_on' => '2027-06-13',
            'status' => $status,
        ]);

        $this->entries = [];
        $this->matchNo = 0;
    }

    /** What the delegate enters before sending. */
    private function completeCard(): void
    {
        $player = $this->tournament->rosterEntries()->value('player_id');

        $this->tournament->update([
            'organizer_president' => 'Neko Nekić',
            'leader' => 'Neko Nekić',
            'referees' => 'Neko Nekić',
            'timekeeper' => 'Neko Nekić',
            'charity_amount' => 0,
            'top_scorer_id' => (new TournamentSubmission($this->tournament))->leadingScorers()['playerIds'][0] ?? null,
            'best_player_id' => $player,
            'best_goalkeeper_id' => $player,
        ]);
        $this->tournament->matches()->reorder()->whereNotNull('away_entry_id')->update(['home_fouls' => 0, 'away_fouls' => 0]);
    }

    /** Approves the current tournament as an admin. */
    private function approve(?string $thirdPlace = null): void
    {
        $admin = User::query()->where('role', UserRole::Admin)->first() ?? User::factory()->create(['role' => UserRole::Admin]);

        $this->completeCard();

        (new TournamentApproval)->approve(
            $this->tournament,
            $admin,
            $thirdPlace !== null ? $this->entries[$thirdPlace]->id : null,
        );
    }

    private function entry(string $name, ?string $reentryOf = null, RegistrationStatus $status = RegistrationStatus::Registered, ?TournamentGroup $group = null): void
    {
        $team = Team::firstOrCreate(['name' => $name]);

        $this->entries[$reentryOf === null ? $name : $name.'*'] = TournamentTeam::create([
            'tournament_id' => $this->tournament->id,
            'team_id' => $team->id,
            'group_id' => $group?->id,
            'is_reentry' => $reentryOf !== null,
            'reentry_of_id' => $reentryOf !== null ? $this->entries[$reentryOf]->id : null,
            'status' => $status,
        ]);
    }

    /** A played match; the first entry wins with the given score. */
    private function win(string $winner, string $loser, int $round, MatchStage $stage = MatchStage::Knockout, string $score = '2:1', ?TournamentGroup $group = null): GameMatch
    {
        [$winnerGoals, $loserGoals] = array_map('intval', explode(':', $score));

        return GameMatch::create([
            'tournament_id' => $this->tournament->id,
            'group_id' => $group?->id,
            'stage' => $stage,
            'round' => $round,
            'match_no' => ++$this->matchNo,
            'home_entry_id' => $this->entries[$winner]->id,
            'away_entry_id' => $this->entries[$loser]->id,
            'home_score' => $winnerGoals,
            'away_score' => $loserGoals,
            'result_type' => MatchResultType::Played,
            'winner_entry_id' => $this->entries[$winner]->id,
            'status' => MatchStatus::Finished,
        ]);
    }

    private function bye(string $entry, int $round): void
    {
        GameMatch::create([
            'tournament_id' => $this->tournament->id,
            'stage' => MatchStage::Knockout,
            'round' => $round,
            'match_no' => ++$this->matchNo,
            'home_entry_id' => $this->entries[$entry]->id,
            'away_entry_id' => null,
            'result_type' => MatchResultType::Bye,
            'winner_entry_id' => $this->entries[$entry]->id,
            'status' => MatchStatus::Finished,
        ]);
    }

    /**
     * @param  Collection<int, EntryResult>  $results
     * @return array<string, array{int, int}> name → [placement, points]
     */
    private function table(Collection $results): array
    {
        $names = array_flip(array_map(fn (TournamentTeam $entry): int => $entry->id, $this->entries));

        return $results->mapWithKeys(fn (EntryResult $result): array => [
            $names[$result->entry->id] => [$result->placement, $result->points],
        ])->all();
    }
}
