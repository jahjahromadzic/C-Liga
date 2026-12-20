<?php

namespace Tests\Feature\League;

use App\Enums\MatchResultType;
use App\Enums\MatchStage;
use App\Enums\MatchStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentType;
use App\League\DrawException;
use App\League\KnockoutDraw;
use App\Models\GameMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

/**
 * Rules: docs/LEAGUE_RULES.md, section 9.
 */
class KnockoutDrawTest extends TestCase
{
    use BuildsTournaments;
    use RefreshDatabase;

    private function newTournament(string ...$teams): void
    {
        $this->tournament(TournamentType::Regular, TournamentFormat::Knockout, TournamentStatus::Planned);

        foreach ($teams as $team) {
            $this->entry($team);
        }
    }

    private function draw(int $seed = 1): KnockoutDraw
    {
        return new KnockoutDraw($this->tournament, new Randomizer(new Mt19937($seed)));
    }

    private function id(string $entry): int
    {
        return $this->entries[$entry]->id;
    }

    /** Home team wins every match that is still to be played. */
    private function playAll(): void
    {
        GameMatch::query()
            ->where('tournament_id', $this->tournament->id)
            ->where('status', MatchStatus::Scheduled)
            ->get()
            ->each(fn (GameMatch $match) => $match->update([
                'home_score' => 1,
                'away_score' => 0,
                'winner_entry_id' => $match->home_entry_id,
                'status' => MatchStatus::Finished,
            ]));
    }

    /** @return list<int> */
    private function byeEntries(): array
    {
        return GameMatch::query()
            ->where('tournament_id', $this->tournament->id)
            ->where('result_type', MatchResultType::Bye)
            ->pluck('home_entry_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function test_round_one_pairs_every_team_once(): void
    {
        $this->newTournament('A', 'B', 'C', 'D', 'E', 'F');

        $matches = $this->draw()->drawRandom();

        $this->assertCount(3, $matches);
        $this->assertSame([1, 2, 3], $matches->pluck('match_no')->all());
        $this->assertTrue($matches->every(fn (GameMatch $m): bool => $m->round === 1 && $m->stage === MatchStage::Knockout && $m->status === MatchStatus::Scheduled));

        $placed = $matches->flatMap(fn (GameMatch $m): array => [$m->home_entry_id, $m->away_entry_id])->sort()->values()->all();
        $this->assertSame(collect($this->entries)->pluck('id')->sort()->values()->all(), $placed);
        $this->assertSame(TournamentStatus::InProgress, $this->tournament->refresh()->status);
    }

    public function test_odd_number_of_teams_gives_one_bye(): void
    {
        $this->newTournament('A', 'B', 'C', 'D', 'E');

        $matches = $this->draw()->drawRandom();
        $bye = $matches->filter(fn (GameMatch $m): bool => $m->result_type === MatchResultType::Bye);

        $this->assertCount(3, $matches);
        $this->assertCount(1, $bye);
        $this->assertSame(MatchStatus::Finished, $bye->first()?->status);
        $this->assertSame($bye->first()?->home_entry_id, $bye->first()?->winner_entry_id);
    }

    public function test_next_round_waits_for_all_results(): void
    {
        $this->newTournament('A', 'B', 'C', 'D');
        $this->draw()->drawRandom();

        $this->expectException(DrawException::class);
        $this->draw()->drawRandom();
    }

    public function test_twenty_two_teams_like_skokovi_cup(): void
    {
        $this->newTournament(...array_map(fn (int $n): string => "T{$n}", range(1, 22)));

        $rounds = [];
        do {
            $matches = $this->draw(7)->drawRandom();
            $rounds[] = [
                $matches->filter(fn (GameMatch $m): bool => ! $m->isBye())->count(),
                $matches->filter(fn (GameMatch $m): bool => $m->isBye())->count(),
            ];
            $this->playAll();
        } while ($matches->first()?->stage !== MatchStage::Final);

        // [played, byes] per round: 22 → 11 → 6 → 3 → 2 → 1
        $this->assertSame([[11, 0], [5, 1], [3, 0], [1, 1], [1, 0]], $rounds);
        $this->assertSame(count($this->byeEntries()), count(array_unique($this->byeEntries())));

        // The draw feeds the points: winner 63, runner-up 31, third 19 (2026 table).
        $this->tournament->refresh()->update(['status' => TournamentStatus::Submitted]);
        $this->approve();

        $points = $this->tournament->registrations()->orderBy('placement')->limit(3)->pluck('points')->all();
        $this->assertSame([63, 31, 19], array_map('intval', $points));
    }

    public function test_a_team_never_gets_a_second_bye(): void
    {
        foreach (range(1, 8) as $seed) {
            $this->newTournament('A', 'B', 'C', 'D', 'E');
            $this->draw()->drawManual([[$this->id('A'), $this->id('B')], [$this->id('C'), $this->id('D')]], byeEntryId: $this->id('E'));
            $this->playAll();

            // Round 2: A, C, E → one match and one bye, never for E again.
            $this->draw($seed)->drawRandom();

            $this->assertSame(2, count(array_unique($this->byeEntries())), "seed {$seed}");
        }
    }

    public function test_manual_draw_keeps_the_drawn_order(): void
    {
        $this->newTournament('A', 'B', 'C', 'D');

        $matches = $this->draw()->drawManual([[$this->id('D'), $this->id('A')], [$this->id('B'), $this->id('C')]]);

        $this->assertSame([$this->id('D'), $this->id('B')], $matches->pluck('home_entry_id')->all());
        $this->assertSame([$this->id('A'), $this->id('C')], $matches->pluck('away_entry_id')->all());
    }

    public function test_manual_draw_must_cover_every_team_exactly_once(): void
    {
        $this->newTournament('A', 'B', 'C', 'D', 'E');
        $draw = $this->draw();

        $invalid = [
            'team missing' => [[[$this->id('A'), $this->id('B')]], $this->id('E')],
            'team twice' => [[[$this->id('A'), $this->id('B')], [$this->id('A'), $this->id('C')]], $this->id('E')],
            'no bye for odd' => [[[$this->id('A'), $this->id('B')], [$this->id('C'), $this->id('D')]], null],
        ];

        foreach ($invalid as $case => [$pairs, $bye]) {
            try {
                $draw->drawManual($pairs, $bye);
                $this->fail("Accepted: {$case}");
            } catch (DrawException) {
                $this->assertSame(0, GameMatch::count(), $case);
            }
        }
    }

    public function test_manual_bye_cannot_go_to_a_team_that_had_one(): void
    {
        $this->newTournament('A', 'B', 'C', 'D', 'E');
        $this->draw()->drawManual([[$this->id('A'), $this->id('B')], [$this->id('C'), $this->id('D')]], byeEntryId: $this->id('E'));
        $this->playAll();

        $this->expectException(DrawException::class);
        $this->draw()->drawManual([[$this->id('A'), $this->id('C')]], byeEntryId: $this->id('E'));
    }

    public function test_reentries_play_each_other_in_round_one(): void
    {
        $this->newTournament('A', 'B', 'C', 'D', 'E');
        $this->draw()->drawManual([[$this->id('A'), $this->id('B')], [$this->id('C'), $this->id('D')]], byeEntryId: $this->id('E'));
        $this->playAll();
        $this->entry('B', reentryOf: 'B');
        $this->entry('D', reentryOf: 'D');

        $matches = $this->draw()->drawRandom();

        $this->assertCount(1, $matches);
        $this->assertSame(1, $matches->first()?->round);
        $this->assertEqualsCanonicalizing([$this->id('B*'), $this->id('D*')], [$matches->first()?->home_entry_id, $matches->first()?->away_entry_id]);

        // Round 2 only after the re-entry match: A, C, E and its winner.
        $this->playAll();
        $this->assertSame(2, $this->draw()->next()->round);
        $this->assertCount(4, $this->draw()->next()->entries);
    }

    public function test_odd_reentry_plays_the_team_that_had_the_bye(): void
    {
        $this->newTournament('A', 'B', 'C', 'D', 'E');
        $this->draw()->drawManual([[$this->id('A'), $this->id('B')], [$this->id('C'), $this->id('D')]], byeEntryId: $this->id('E'));
        $this->playAll();
        $this->entry('B', reentryOf: 'B');

        $matches = $this->draw()->drawRandom();

        $this->assertCount(1, $matches);
        $this->assertSame([], $this->byeEntries());
        $this->assertSame(MatchStatus::Scheduled, $matches->first()?->status);
        $this->assertEqualsCanonicalizing([$this->id('E'), $this->id('B*')], [$matches->first()?->home_entry_id, $matches->first()?->away_entry_id]);
    }

    public function test_final_with_a_match_for_third_place(): void
    {
        $this->newTournament('A', 'B', 'C', 'D');
        $this->draw()->drawManual([[$this->id('A'), $this->id('B')], [$this->id('C'), $this->id('D')]]);
        $this->playAll();

        $matches = $this->draw()->drawRandom(thirdPlaceMatch: true);

        $this->assertSame([MatchStage::ThirdPlace, MatchStage::Final], $matches->pluck('stage')->all());
        $this->assertEqualsCanonicalizing([$this->id('B'), $this->id('D')], [$matches[0]->home_entry_id, $matches[0]->away_entry_id]);
        $this->assertEqualsCanonicalizing([$this->id('A'), $this->id('C')], [$matches[1]->home_entry_id, $matches[1]->away_entry_id]);

        $this->expectException(DrawException::class);
        $this->draw()->next(); // nothing left to draw
    }

    public function test_no_draw_after_the_tournament_is_submitted(): void
    {
        $this->newTournament('A', 'B');
        $this->tournament->update(['status' => TournamentStatus::Submitted]);

        $this->expectException(DrawException::class);
        $this->draw()->drawRandom();
    }
}
