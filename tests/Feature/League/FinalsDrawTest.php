<?php

namespace Tests\Feature\League;

use App\Enums\MatchStage;
use App\Enums\PointAdjustmentReason;
use App\Enums\RegistrationStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\Enums\UserRole;
use App\Filament\Resources\Seasons\Pages\EditSeason;
use App\League\DrawException;
use App\League\FinalsDraw;
use App\League\MatchResult;
use App\League\TournamentApproval;
use App\Models\GameMatch;
use App\Models\PointAdjustment;
use App\Models\Season;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Rules: docs/LEAGUE_RULES.md, sections 2.4 and 7.
 */
class FinalsDrawTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    private Tournament $finals;

    /**
     * One approved tournament of 8 teams; adjustments make the table T1 > T2 > ... > T8:
     * T1 35, T2 27, T3 24, T4 23, T5 21, T6 20, T7 19, T8 18 (20 bonus included).
     */
    private function season(bool $approved = true): void
    {
        $this->tournament();
        foreach (range(1, 8) as $n) {
            $this->entry("T{$n}");
        }
        $this->win('T1', 'T8', 1);
        $this->win('T2', 'T7', 1);
        $this->win('T3', 'T6', 1);
        $this->win('T4', 'T5', 1);
        $this->win('T1', 'T4', 2);
        $this->win('T2', 'T3', 2);
        $this->win('T1', 'T2', 3, MatchStage::Final);

        if ($approved) {
            $this->approve(thirdPlace: 'T3');
        }

        foreach (['T6' => -1, 'T7' => -2, 'T8' => -3] as $team => $points) {
            PointAdjustment::create([
                'season_id' => Season::firstOrFail()->id,
                'team_id' => Team::where('name', $team)->firstOrFail()->id,
                'points' => $points,
                'reason' => PointAdjustmentReason::Manual,
            ]);
        }

        $this->tournament(TournamentType::Finals, TournamentFormat::Knockout, TournamentStatus::Planned);
        $this->finals = $this->tournament;
    }

    private function draw(): FinalsDraw
    {
        return new FinalsDraw($this->finals);
    }

    private function entryId(string $team): int
    {
        return (int) TournamentTeam::query()
            ->where('tournament_id', $this->finals->id)
            ->where('team_id', Team::where('name', $team)->firstOrFail()->id)
            ->value('id');
    }

    /** @return list<string> team names by seed */
    private function seeds(): array
    {
        return $this->draw()->register()->map(fn (TournamentTeam $entry): string => $entry->team->name)->values()->all();
    }

    /** @param  iterable<GameMatch>  $matches */
    private function homeWins(iterable $matches): void
    {
        foreach ($matches as $match) {
            if (! $match->isBye()) {
                (new MatchResult)->finish($match, 2, 0);
            }
        }
    }

    /** @return list<array{int, int|null}> */
    private function pairs(iterable $matches): array
    {
        $pairs = [];
        foreach ($matches as $match) {
            $pairs[] = [$match->home_entry_id, $match->away_entry_id];
        }

        return $pairs;
    }

    public function test_the_best_six_of_the_table_are_seeded(): void
    {
        $this->season();

        $this->assertSame(['T1', 'T2', 'T3', 'T4', 'T5', 'T6'], $this->seeds());
    }

    public function test_a_team_that_withdraws_is_replaced_by_the_seventh(): void
    {
        $this->season();
        $this->seeds();

        TournamentTeam::query()->whereKey($this->entryId('T2'))->update(['status' => RegistrationStatus::Withdrawn]);

        $this->assertSame(['T1', 'T3', 'T4', 'T5', 'T6', 'T7'], $this->seeds());
    }

    public function test_the_bracket_follows_the_table_to_the_final(): void
    {
        $this->season();
        $this->seeds();

        $round1 = $this->draw()->drawNextRound();
        $this->assertSame([
            [$this->entryId('T4'), $this->entryId('T5')],
            [$this->entryId('T3'), $this->entryId('T6')],
            [$this->entryId('T1'), null],
            [$this->entryId('T2'), null],
        ], $this->pairs($round1));
        $this->homeWins($round1);

        $semis = $this->draw()->drawNextRound();
        $this->assertSame([
            [$this->entryId('T1'), $this->entryId('T4')],
            [$this->entryId('T2'), $this->entryId('T3')],
        ], $this->pairs($semis));
        $this->homeWins($semis);

        $final = $this->draw()->drawNextRound();
        $this->assertSame([[$this->entryId('T1'), $this->entryId('T2')]], $this->pairs($final));
        $this->assertSame(MatchStage::Final, $final[0]->stage);
        $this->homeWins($final);

        // No match for 3rd place: the admin picks it from the semi-final losers (čl. 7.7).
        $this->finals->refresh()->update(['status' => TournamentStatus::Submitted]);
        $this->tournament = $this->finals;
        $this->entries = ['T3' => TournamentTeam::query()->findOrFail($this->entryId('T3'))];
        $this->approve(thirdPlace: 'T3');

        $placings = TournamentTeam::query()->where('tournament_id', $this->finals->id)
            ->whereNotNull('placement')->orderBy('placement')->limit(3)->pluck('id')->all();
        $this->assertSame([$this->entryId('T1'), $this->entryId('T2'), $this->entryId('T3')], array_map('intval', $placings));

        // The Finale gives no league points.
        $this->assertSame(0, (int) TournamentTeam::query()->where('tournament_id', $this->finals->id)->sum('points'));
    }

    public function test_teams_are_fixed_once_the_bracket_exists(): void
    {
        $this->season();
        $this->seeds();
        $this->draw()->drawNextRound();

        $this->expectException(DrawException::class);
        $this->draw()->register();
    }

    public function test_six_teams_are_needed(): void
    {
        $this->season();

        $this->expectException(DrawException::class);
        $this->draw()->drawNextRound(); // nobody registered yet
    }

    /** Two teams with the same points, placings, tournaments and goals, that never met. */
    private function tie(string $better, string $worse): void
    {
        PointAdjustment::create([
            'season_id' => Season::firstOrFail()->id,
            'team_id' => Team::where('name', $worse)->firstOrFail()->id,
            'points' => 1,
            'reason' => PointAdjustmentReason::Manual,
        ]);
        // A placing cannot be shared at one tournament, so the same one is written for both.
        $place = TournamentTeam::query()->where('team_id', Team::where('name', $better)->firstOrFail()->id)->whereNotNull('placement')->value('placement');
        TournamentTeam::query()->where('team_id', Team::where('name', $worse)->firstOrFail()->id)->whereNotNull('placement')->update(['placement' => $place]);
    }

    public function test_the_alphabet_does_not_decide_who_plays_the_finale(): void
    {
        $this->season();
        $this->tie('T6', 'T7'); // both 20 points

        $this->assertThrows(fn () => $this->draw()->register(), DrawException::class, 'T6, T7');

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        $season = Season::firstOrFail();
        $seventh = Team::where('name', 'T7')->firstOrFail();
        Livewire::test(EditSeason::class, ['record' => $season->id])
            ->callAction('tie', ['team_id' => $seventh->id])
            ->assertHasNoActionErrors()
            ->assertActionHidden('tie');

        $this->assertSame(['T1', 'T2', 'T3', 'T4', 'T5', 'T7'], $this->seeds());
    }

    public function test_a_withdrawal_stays_while_the_league_decides_who_comes_in(): void
    {
        $this->season();
        $this->tie('T7', 'T8');
        $this->seeds();
        $delegate = User::factory()->create();
        $this->finals->update(['delegate_id' => $delegate->id]);

        $this->actingAs($delegate)->post(route('delegate.finals.withdraw', [$this->finals, $this->entryId('T2')]));
        $this->assertSame(RegistrationStatus::Withdrawn, TournamentTeam::findOrFail($this->entryId('T2'))->status);

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));
        Livewire::test(EditSeason::class, ['record' => Season::firstOrFail()->id])
            ->callAction('tie', ['team_id' => Team::where('name', 'T8')->firstOrFail()->id])
            ->assertHasNoActionErrors();

        $this->assertSame(['T1', 'T3', 'T4', 'T5', 'T6', 'T8'], $this->seeds());
    }

    public function test_the_pairs_wait_when_the_table_changes_after_the_teams_were_taken(): void
    {
        $this->season();
        $this->seeds();
        $regular = Tournament::query()->where('type', TournamentType::Regular)->firstOrFail();
        (new TournamentApproval)->reopen($regular);

        $this->assertThrows(fn () => $this->draw()->drawNextRound(), DrawException::class, 'odobreni svi turniri');

        (new TournamentApproval)->approve($regular, User::firstOrFail(), (int) $regular->registrations()->whereRelation('team', 'name', 'T4')->value('id'));
        PointAdjustment::create([
            'season_id' => $regular->season_id,
            'team_id' => Team::where('name', 'T8')->firstOrFail()->id,
            'points' => 50,
            'reason' => PointAdjustmentReason::Manual,
        ]);
        $this->assertThrows(fn () => $this->draw()->drawNextRound(), DrawException::class, 'Tabela lige se promijenila');

        $this->assertSame('T8', $this->seeds()[0]);
        $this->assertCount(4, $this->draw()->drawNextRound());
    }

    public function test_the_season_must_be_finished_first(): void
    {
        $this->season(approved: false);

        $this->expectException(DrawException::class);
        $this->draw()->register();
    }

    public function test_the_delegate_makes_the_teams_and_the_pairs(): void
    {
        $this->season();
        $delegate = User::factory()->create();
        $this->finals->update(['delegate_id' => $delegate->id]);
        $this->actingAs($delegate);

        $this->post(route('delegate.finals.teams', $this->finals));
        $this->assertCount(6, $this->draw()->seeded());

        $this->post(route('delegate.finals.withdraw', [$this->finals, $this->entryId('T1')]));
        $this->assertSame('T2', $this->draw()->seeded()->first()?->team?->name);
        $this->assertCount(6, $this->draw()->seeded());

        $this->post(route('delegate.finals.pairs', $this->finals));
        $this->assertSame(4, $this->finals->matches()->count()); // two matches, two teams wait
        $this->get(route('delegate.draw.show', $this->finals))->assertOk();
    }
}
