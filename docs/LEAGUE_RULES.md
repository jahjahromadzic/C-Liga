# C-Liga — League logic specification

Source: _Propozicije C-Lige 2026_ (rulebook, articles cited as `čl. X.Y`), checked against the
2026 documents: _Karton turnira 2026_ (20 tournament cards), _Ekipni poredak 2026_ (points per
team per tournament), _Bilten 2026_ and _Lista igrača za Finale 2026_.

Every rule below is marked:

- **Confirmed**: stated in the rulebook and matching the 2026 results.
- **Inferred**: not written explicitly, but the 2026 results only make sense this way.
- **Open**: rulebook and 2026 results disagree or say nothing. To be confirmed with the league
  before it is coded as final. Until then the code uses the default given here, kept as a
  season rule where possible so it can change without code changes.

---

## 1. Tournament points (bodovi s turnira)

### 1.1 Knockout ladder — Confirmed (čl. 17.6, 2.6, 4.6)

| Result at the tournament | Rounds won | Points |
| ------------------------ | ---------- | ------ |
| Took part, lost round 1  | 0          | 1      |
| Lost round 2             | 1          | 3      |
| Lost round 3             | 2          | 7      |
| Lost round 4             | 3          | 15     |
| Lost round 5             | 4          | 31     |
| Lost round 6             | 5          | 63     |
| Won a 6-round tournament | 6          | 127    |

Formula: `points = 2^(roundsWon + 1) - 1`
(1 for taking part, then +2, +4, +8 … for each round won; the final winner "doubles", čl. 4.6,
which gives the same number.)

Season rules used: `participation_points = 1`, `first_advance_points = 2`.

2026 check: every knockout tournament's points fit this ladder (winners 31, 63 or 127
depending on the number of rounds).

### 1.2 A bye counts as a round won — Inferred (čl. 8.6)

Brackets with an odd number of teams give one team a bye (slobodna ekipa). The 2026 results
only add up if a bye counts as a round won. Example, Skokovi Cup (22 teams): 63, 31, 19, then
7, 7, 7 — three teams reached the semi-final round, one of them went straight to the final.

A team can have at most one bye per tournament (čl. 8.6). The system will enforce this.

### 1.3 Third place — Confirmed (čl. 3.6, 14.6)

The third-placed team gets its points plus **half of the points it earned in its last won
round**: `points + 2^(roundsWon - 1)`.

| Third place after | Points                                                               |
| ----------------- | -------------------------------------------------------------------- |
| 2 rounds won (7)  | 7 + 2 = **9** (Miostrah, Koprivski dani)                             |
| 3 rounds won (15) | 15 + 4 = **19** (most tournaments)                                   |
| 4 rounds won (31) | 31 + 8 = **39** (Gata, KUP Salih Omerčević, Tržac, Kudići, Konjodor) |

If there is no match for third place, third place is decided "on the results of the tournament"
(čl. 14.6). The system lets the admin pick the third-placed team among the semi-final losers.

**Open (Q1):** Brekovica 2026 shows third place = **35** (31 + 4). By the rule above it should
be 39. Either a mistake in the document or a different rule for group tournaments.

### 1.4 Group stage — Worked out from the 2026 results, to be confirmed (čl. 13.6, 9.13)

Going through a group counts as **two rounds won for the group winner** and as **one for the
runner-up**, also when two teams go through. After that every round counts as usual, so a runner-up
stays one step behind a group winner who came equally far. Placing follows the round reached.

Čl. 9.13 says "double" only when one team goes through, but the league counted this way at all three
group tournaments of 2026. The number of matches on the cards shows two teams from each group:

| Tournament | Teams | Matches (group + knockout) | Points as published                               |
| ---------- | ----- | -------------------------- | ------------------------------------------------- |
| Gata       | 20    | 19 + 13 = 32               | all fit                                           |
| Tržac      | 18    | 18 + 11 = 29               | all but one team                                  |
| Brekovica  | 24    | 24 + 15 = 39               | all but the third team (35 instead of 39, see Q1) |

**Open (Q2):** the league confirms the rule above. Also: does a runner-up who does not go through
(one team per group) get anything? Čl. 13.6 says it "is also scored" and 9.13 refers to the 2025
rulebook, which we do not have. Default: only the point for taking part.

### 1.5 Re-entry (dodatna prijava) — Confirmed (čl. 6.6, 15.6, 16.6)

In knockout tournaments a team that lost its first match may enter again once, under the same
name, for round 1 only. The re-entry earns **0 points** (shown as `-` and marked `*` in the
2026 table). The team's points come from its first entry only.

Season rule used: re-entry points = 0 (fixed).

**Open (Q3):** what if the re-entry goes far, e.g. wins the tournament? 2026 has no such case.
Default: still 0 points, but the placing is shown.

### 1.6 Disqualification — Inferred (čl. 7.13)

A disqualified team (DISKV., 39 cases in 2026) gets **0 points**, also no participation point.

**Open (Q4):** confirm that DISKV. also loses the participation point.

### 1.7 No-show — Confirmed (čl. 20.6)

A team that does not come without excuse: −1 point (point adjustment) and a 50 KM fine.
It cannot play again until the fine is paid.

### 1.8 Snapshot

When the admin approves a tournament, placing, rounds won and points are stored on the
registration. Later rule changes never change an approved tournament.

---

## 2. League table (tabela lige)

### 2.1 Total — Confirmed (čl. 1.6, 2.6, 9.6)

`total = Σ points from approved regular tournaments + Σ point adjustments + full attendance bonus`

- Only **approved** tournaments count.
- The **Finale** never gives league points.
- **Full attendance bonus**: +20 to a team that took part in every tournament of the season
  (čl. 9.6). Calculated, not stored.
- A point adjustment from a tournament (a no-show) counts once that tournament is approved, like
  its points. Adjustments without a tournament count at once.
- **Points belong to the base team name** (čl. 3.4, 5.4): "Boss Star & Autoservis ASKO" at one
  tournament is still "Boss Star" in the league table.

### 2.2 Point adjustments — Confirmed

| Reason                       | Points                              | Rule     |
| ---------------------------- | ----------------------------------- | -------- |
| No-show                      | −1                                  | čl. 20.6 |
| Unpaid team membership       | all points of the season removed    | čl. 3.3  |
| Name change without approval | loses points won so far             | čl. 1.4  |
| Skipped the Finale           | −20, applied to the **next** season | čl. 7.9  |
| Decision of the Radna grupa  | any                                 | čl. 7.16 |

### 2.3 Tie-break — Confirmed (čl. 5.6)

1. more **better placings** (more 1st places, then more 2nd places, and so on)
2. more **tournaments played**
3. **head-to-head** matches
4. total **goal difference**
5. a play-off match on neutral ground (outside the system). When this matters for the Finale, its
   teams cannot be taken until the admin enters on the season which team is better
   ("Riješi izjednačene ekipe", `seasons.tie_order`). Elsewhere such teams are ordered by name.

### 2.4 Finale qualification — Confirmed (čl. 7.6, 5.7, 6.9)

- A team needs at least **33 %** of the season's tournaments to qualify.
- Top **6** qualified teams play the Finale.
- If a team withdraws, everyone below moves up one place and the 7th joins.

---

## 3. Top scorers (najbolji strijelac) — Confirmed (čl. 18.6, 5.13, 11.13)

- Only goals from the **first phase** (regular tournaments, not the Finale) count.
- Goals from **forfeits** (par-forfe 3:0) count in the score, never for scorers.
- **Own goals** count for the team, never for a scorer.
- Tie-break: 1) more goals in fewer matches (all scheduled matches), 2) more goals in the
  later, more important matches, 3) player from the better-placed team, 4) shared award.

Nomination for individual awards requires 33 % participation (čl. 19.6).

---

## 4. Group standings (bod sistem) — Confirmed (čl. 1.13 – 10.13)

- Everyone plays everyone in the group. Win 3, draw 1, loss 0.
- A draw goes straight to 6 m penalties (3 + 1 by 1) (čl. 4.13).
- Order: points → head-to-head → goal difference → goals scored → better placing in this
  tournament in earlier years → better C-Liga placing in earlier seasons → lots (admin decides).
- A team that lost a match of the group by an awarded result (did not come, gave it up): none of its
  matches count and it is last (čl. 6.13). The table shows it as "Utakmice poništene". Q21.
- Equal points after penalties: the team that won the penalties is ahead (čl. 10.13).

---

## 5. Rosters and eligibility — Confirmed

| Rule                                | Value                           | Article     |
| ----------------------------------- | ------------------------------- | ----------- |
| Max players per team per tournament | 13                              | 1.11, 10.11 |
| Free players                        | 10; each one over 10 pays 50 KM | 10.6, 10.11 |
| One team per player per tournament  | enforced in the database        | 11.6        |
| Max players on the match sheet      | 10 + 3                          | 2.11        |
| Minimum to start a match            | 2 players + goalkeeper          | 7.11        |
| Unpaid membership (10 KM / season)  | team cannot register            | 2.3, 3.3    |
| Unpaid red card fine (30 KM)        | player and team cannot play     | 5.3, 10.16  |
| Player under suspension             | cannot play for any team        | 11.11       |

## 6. Cards and suspensions — Confirmed (čl. 11.16, 4.16, 10.16, 8.16)

- Code: `app/League/Discipline.php`.
- **Yellow cards** add up within one tournament: after the **3rd** the player misses the team's
  next match, then counting starts again. All yellows reset at the end of the tournament.
- **Second yellow in the same match = red card** (confirmed by the project owner, 22.12.2026;
  not written in the Propozicije we have), with the same fine.
- **Red card**: the player leaves the match. Fine 30 KM, recorded automatically, owed by the player
  and the team, paid at the tournament right after the match (čl. 5.3). Until somebody pays,
  neither of them may play (čl. 10.16): the team's next match cannot start. The delegate confirms
  the payment on the match screen; his name is stored with it.
- Open (Q19): does a player with a red card miss the next match automatically? Čl. 4.16 only says
  the Radna grupa decides. Default: he may play once the fine is paid.
- Open (Q20): do two yellows in one match also count towards the three? Default: no.
- Suspensions start automatically from the offence and run for the matches/tournaments decided.

## 7. Finale — Confirmed (čl. 2.7, 4.7, 1.9 – 9.9)

- 6 teams. Round 1: 4 vs 5, 3 vs 6. Semi-finals: 1 vs winner of 4–5, 2 vs winner of 3–6. Final.
  No match for 3rd place; 3rd/4th decided on earlier results (čl. 7.7).
- Code: `app/League/FinalsDraw.php`. No draw: the bracket follows the league table. Teams are
  registered with seeds 1–6 only when every regular tournament of the season is approved; a
  withdrawn team is replaced by registering again (the 7th joins, seeds move up). Once the
  bracket exists the teams are fixed. The admin picks 3rd place when approving. If the league table
  changes before round 1 is made, the teams have to be taken again.
- The delegate makes the teams and the pairs on the draw page; a team can withdraw until round 1
  is made. Teams are not added or removed by hand. Not checked yet: the Finale rules for players
  (next line).
- Squad: max 12, from players who played for the team at least once this season; max 3 new
  players at 100 KM each.
- A team that does not turn up: match registered 3:0, those goals do not count for scorers
  and are not in the total of goals (čl. 5.9).
- Unjustified absence: 500 KM and −20 points next season.

---

## 8. Publishing results — Decision (project owner)

- There is no live score during a match. Matches often start late, so a running score would be unreliable.
- The delegate may enter goals during the match or all at once at the end, but guests see nothing
  until the delegate marks the match as finished. Then the result, scorers, pairs and group table
  update for everyone who has the page open, within 15 seconds and without a reload. The page
  asks the server for news (polling); there is no Reverb, because a result every 20 minutes does
  not need another server that has to run all the time. The league table and the season's scorers
  change when the league approves the tournament.
- The public schedule shows the order of matches; kick-off times are only approximate
  ("orijentaciono") and are never used for any calculation.
- Each match shows a status derived from the order, not from the clock:
  "Na terenu" (started by the delegate, no score shown), "Slijedi" (the first match after the
  last finished one that is not yet started), "Na rasporedu" (the rest), "Završeno" (with result).
  No minute estimates ("za 5 min"), because delays make them unreliable.
- The delegate can change the order on the day (e.g. a team is late), and the statuses follow it.

## 9. Knockout draw (žrijeb) — Decision (project owner), as the league plays it

Code: `app/League/KnockoutDraw.php`.

- The draw is made **one round at a time**, after every result of the previous round is entered.
  There is no bracket drawn in advance: an even number at the start does not keep every round
  even (24 → 12 → 6 → 3), and re-entries join after round 1.
- For each round the delegate chooses: **random** (the software draws) or **manual** (the delegate
  enters the pairs from a physical draw, in the drawn order). The software checks that every team
  of the round appears exactly once.
- Odd number of teams: one team goes through without playing (bye, counts as a round won, see 1.2).
  Random draw: the software picks it at random. Manual: the delegate picks it. A team can have at
  most one bye per tournament (čl. 8.6).
- Round 1 is drawn from the registrations confirmed on the day (status "registered").
- Re-entry (dokup), code `app/League/ReentryRegistration.php`: on the draw page the delegate adds
  teams that lost their first match, until round 2 is drawn. A team that never came cannot. The
  re-entry plays with the players of the first registration; yellow cards and fines stay.
  Re-entries are drawn when every round-1 match is finished.
- Re-entries (1.5) are drawn among themselves as extra round-1 matches. With an odd number of them,
  the team that had the round-1 bye plays one of them instead (Q11, default until the league answers).
  Round 2 can be drawn only when these matches are played too.
- Two teams left: the final. The delegate can add a match for 3rd place between the two teams
  that lost the previous round.
- Tournaments with groups: see section 10.

## 10. Group stage (grupe) — Decision (project owner), as the league plays it

Code: `app/League/GroupDraw.php`, `GroupStandings.php`, `GroupStage.php`.

- No seeds: every team is drawn into a group, random (software) or manual (physical draw).
- Usually 3 or 4 teams per group; 1 or 2 teams per group go through (set by the delegate).
  Groups are as even as possible (14 teams in 4 groups: 4, 4, 3, 3) and named A, B, C...
- Everyone plays everyone. The software makes the schedule: kolo 1 of every group, then kolo 2,
  so nobody plays two matches in a row when there is more than one group.
- Group table: section 4. Head-to-head is taken among all the teams with equal points
  (points in their matches, then 6 m penalties won against them, čl. 10.13); then goal
  difference and goals scored of the whole group. — Inferred: the Propozicije do not say what
  happens when three teams are equal; this is the usual reading.
- Teams still equal on every rule are marked as tied. If the tie is on the line between going
  through and going out, the knockout cannot be drawn until the delegate sets their order on the
  draw page (earlier years, lots, čl. 3.13); the admin is not at the tournament. Correcting a group
  result takes the decision back. Tied teams elsewhere keep a fixed order.
- A disqualified team and all its group matches are left out of the table (čl. 6.13).
- When the knockout is drawn, the final group positions are saved.
- Knockout after the groups, the delegate chooses: a new draw (section 9) or crosswise
  (groups in pairs A–B, C–D: 1A–1B with one team through, 1A–2B and 1B–2A with two).
  Two groups with one team through each: the knockout is the final.

## 11. Results on the tournament day — Decision (project owner)

Code: `app/League/MatchResult.php`, `MatchSheet.php`, `MatchSchedule.php`.

- "Počni utakmicu" puts the match on the pitch (status `in_progress`): guests see "Na terenu",
  no score. Starting is optional; a result can be entered straight away.
- Goals and cards are entered one by one, during the match or all at once afterwards. The score is
  the number of goals entered. The first entry starts the match by itself.
- A goal can be an own goal of the opponent (no player) or without a scorer when nobody knows who
  scored; both count for the team, never for the scorers' list. No minutes are entered.
- Second yellow in the same match: the player is shown as sent off. Stored as two yellow cards.
- A player who was sent off gets no more goals or cards in that match. If a goal before the card
  was forgotten, the card is undone first.
- A match starts only when both teams have at least 3 players who may play (čl. 7.11: 2 players
  and a goalkeeper; season rule `min_players_to_start`) and no other match is on the pitch.
- "Poništi zadnje" removes the last goal or card. If the same entry arrives twice (weak signal),
  the second one is refused and the screen shows the saved state.
- Not implemented yet: suspensions decided by the Radna grupa.
- A draw always goes to 6 m penalties (čl. 4.13): the penalty score is required and decides the
  winner. In a group it only matters for the order (section 4).
- Forfeit (par-forfe): 3:0 for the team that was ready; those goals never count for scorers.
- "Utakmica se ne igra" on the match screen: a team did not come (section 12) or it gives the
  match up. Giving up is possible during the match too (also when a team has too few players left);
  goals already entered stay on record but the result is 3:0 and nobody's goals from it count for
  scorers. If the other team already leads by more than three goals, that result stays, as a
  played match with its scorers (čl. 7.11).
- A finished result can be reopened and fixed (project owner, 23.12.2026). Until something was drawn
  from it, everything can change; a wrong winner is noticed at the next draw, which can be repeated
  until its first match starts. Later the tournament cannot go back, so goals, scorers and cards can
  be fixed, but the winner stays, and in a group the same teams go through (equal teams keep the
  order that was decided). Until such a correction is finished guests see the old result (without
  its scorers, who are also left out of the scorers' list and the player's page), and other matches go on. The same when the loser has entered again (dokup). The delegate does it himself
  until he sends the tournament; after that the admin returns it to him.
- Penalties: three kickers each, then one by one (čl. 4.13), so above three goals the difference is
  exactly one.
- "Svi upisi" on the match screen lists every goal and card; any of them can be taken out.
- One pitch, one order. Statuses: Završeno, Na terenu, Slijedi (first match not started),
  Na rasporedu, Otkazano. Byes are not listed.
- The delegate can move a match that has not started one place up or down (swap with the
  neighbouring match that has not started either).
- Nothing changes once the tournament is submitted.

## 12. Teams and players on the tournament day — Decision (project owner)

Code: `app/League/TeamRegistration.php`, `Roster.php`.

- Teams are entered before the tournament day and can be added or removed until the draw.
  Nobody marks who came: absence shows when a match should start.
- "Ekipa se nije pojavila" on the match screen: the other team wins 3:0. If the absent team has
  not finished any other match at this tournament (a bye does not count), it gets no points and the penalties of čl. 20.6 are
  recorded automatically (−1 point, 50 KM). If it already played and left, it only loses the
  match (Q15, default). Reopening the match takes the penalties back, unless the team did not come to
  another match either: then they belong to that one (`matches.absent_entry_id`). Only earlier
  matches (`match_no`) show that a team was here, so entering the same data again gives the same
  penalties. A match that was never played starts from the beginning when it is reopened. Finale: the
  admin decides. A team that never came does not go through its group.
- Players: at most 13, from the 11th on a fee of 50 KM each is recorded automatically (season
  rules). When a player is removed, the fee moves with the list; a paid fee stays on record.
- One team per player per tournament. Once the team has played, only an admin can take a player off
  its list; a player with a goal or a card cannot be removed at all.
- Two people may have the same name (`app/League/KnownPlayers.php`). When the delegate types a new
  player whose name somebody already has, he sees the teams that player played for and a link to
  his profile, and says whether it is him or another person. No birth dates or ID numbers.
- "Preuzmi spisak s prošlog turnira" copies the team's list from its latest other tournament.
- Name of a team (čl. 3.4, 5.4; `app/League/TeamName.php`). A team has one name in the league; the
  points go there. At a tournament it may add a sponsor: "Boss Star & Autoservis ASKO". The
  sponsor is a separate field of the registration (`sponsor`), only for that tournament; the last one
  is offered the next time. After the draw it can be
  added or extended, not changed (čl. 5.4); at the Finale only a name used in the season (čl. 7.4). A
  completely new name is a new team without points (čl. 1.4): the software makes no exception. A name typed
  with "&" is split by itself: the part before it is the team. In 2026 Boss Star played under three
  names and the league added all its points together.
- When a typed name looks like a known team (same first part, one name inside the other, a typing
  error), the delegate says whether it is that team or another one.
- New teams and players count straight away; the admin does not confirm them (he was not there and
  cannot know).
- A team that did not come to another tournament cannot start a match until it pays the 50 KM
  (čl. 20.6), the same as with an unpaid red card. The delegate confirms the payment on the match.
- Not implemented yet: blocking a team or a player because of a suspension or the membership fee.

## 13. System of the tournament — Decision (project owner)

- Length of a match: 2 x 10 to 2 x 15 minutes (čl. 6.15), chosen by the organizer and entered by the
  admin with the tournament.
- The delegate, not the admin, decides whether the tournament is a knockout or groups and then a
  knockout, because it depends on how many teams come. He chooses it with the first draw; after
  that it changes only by repeating that draw. For groups he also chooses how many groups and how many go through.
- The Finale has no draw (section 7).
- Repeating a draw, code `app/League/DrawUndo.php`: the delegate can take back the last draw and make
  it again until the first match of that draw starts (project owner, 23.12.2026). It is always the last
  draw: a knockout round, the matches of re-entries, or the groups. Earlier results and players stay.
  After the first draw is taken back, the system is chosen again and teams can be changed.

## 14. Teams registering themselves — Decision (project owner), not built yet

- A public "Prijavi ekipu" form on the tournament page, without an account, open until a deadline
  set by the admin: team name, contact name and phone, optionally the players.
- A registration waits for confirmation; the team is on the list only once it is accepted.
- The delegate can always enter teams and players himself, as now. Both ways work side by side.
- Built together with the public pages. Still open: who confirms (delegate or organizer) and
  whether the entry fee is paid in advance.

## 15. Best individuals and handing over — Decision (project owner)

Code: `app/League/TournamentSubmission.php`.

- When the final (and every other match) is finished, the delegate enters the best individuals, as
  on the Karton turnira: top scorer, best player, best goalkeeper, fair play team. Not the admin,
  who was not at the tournament; he can only correct them.
- Top scorer: worked out from the goals (own goals, forfeits and unknown scorers left out). Equal
  goals: the player whose team had fewer matches (čl. 11.13 a). Still equal: the delegate chooses
  one of them by čl. 11.13 b and c. Two players sharing the award (11.13 d) is not supported yet.
- C-Duga: the money collected at the tournament.
- Before sending, everything that every Karton of 2026 had must be entered: the three best players
  (if there is anybody to choose from), referees, leader, person at the scoreboard, president of the
  organizing committee, C-Duga (0 when there was none) and the team fouls of every played match
  (dodatak 101, čl. 10.17). Fair play, medical staff and extras may stay empty; the delegate is told,
  also about unpaid red cards.
- Only sending makes a tournament "Predan"; an admin cannot choose that status by hand. Approving
  checks once more that nothing is missing, because the admin can change the card.
- After submitting the delegate can only look at the tournament. The admin checks and approves it, or
  returns it to the delegate ("Vrati delegatu"), who corrects it and sends it again. An approved
  tournament first has its approval taken back ("Poništi odobrenje").
- Third place without a match for it: the admin chooses when approving (Q5).

## 16. Fines and payments at a tournament — Decision (project owner)

Code: `app/League/TournamentCharges.php`.

- The delegate sees every fine and fee of his tournament, and what its teams and players still owe
  from earlier tournaments. Red cards, players over the limit and not coming are recorded
  automatically.
- He confirms a payment with "Plaćeno"; his name and the day are stored. A payment confirmed by
  mistake can be taken back by the one who recorded it or by an admin, until the tournament is
  submitted.
- Entry fees (kotizacija), code `app/League/EntryFees.php`: a list of the teams on the same page, where
  the delegate marks who paid (project owner, 23.12.2026). A re-entry has its own fee (dokup). The amounts
  are set by the admin on the tournament. An unpaid entry fee does not stop a team from playing. A
  team that paid cannot be removed until the payment is taken back. The paid amount is stored, so a
  new price does not change it; without a price the amount stays unknown. The Finale has no entry fee.
- Never shown to guests.
- Users cannot delete their own account, so it stays known who took the money. An admin deactivates
  them.

## 17. Karton turnira (PDF) — Decision (project owner)

Code: `app/League/TournamentCard.php` (numbers), `TournamentCardPdf.php`, `resources/views/pdf`.

- Page 1 is about the tournament, page 2 is the order of all teams with their points (ekipni
  poredak), which the league makes as a document of its own. Re-entries are marked with * and have no
  points; teams that did not come are at the bottom. Until the admin approves the tournament page 2
  says that the order is not final, because he sometimes chooses the third team (čl. 14.6).
- The league makes this document by hand after every tournament (čl. 12.5 obliges the
  delegate to hand in a report). Here it is worked out from the results. Own design, not a copy.
- The delegate sends it to the admins instead of only "handing over"; they see it under the bell in
  the admin panel, open the PDF and approve the tournament.
- It is made every time it is opened, not kept as a file, so there is only one version. At the
  bottom it says whether it is a draft, waiting for the league, or approved.
- Who may open it: admins and the delegate of the tournament. Never guests.
- Team fouls (čl. 18, čl. 8.17): two numbers per match, entered when the match ends or later, until
  the tournament is sent. A match can end without them, but the tournament cannot be sent. Not
  counted live; that is done at the scoreboard. A match with an awarded result has none.
- A team that did not come is not counted, and neither are its players. All matches count in goals
  and minutes, also those with an awarded result, as in the league's own cards from 2026.
- Left out: 10 m shots, number of trophies, years in the league (nobody enters them yet).

## Open questions for the league

| #   | Question                                                          | Default until answered                |
| --- | ----------------------------------------------------------------- | ------------------------------------- |
| Q1  | Brekovica 2026 third place 35 or 39?                              | 39 (by čl. 3.6)                       |
| Q2  | Group winner two rounds, runner-up one, also when two go through? | yes, as counted in 2026               |
| Q3  | Re-entry that goes far (e.g. wins) — still 0 points?              | 0                                     |
| Q4  | Disqualified team keeps the participation point?                  | no (0)                                |
| Q5  | Third place without a 3rd-place match: by which result exactly?   | admin chooses                         |
| Q6  | Referees and officials: track their 10 KM/day fees from season 1? | track names only                      |
| Q7  | Name change: separate name history, or the audit log is enough?   | name per tournament + audit log       |
| Q19 | Red card: does the player miss the next match automatically?      | no, he may play once the fine is paid |
| Q20 | Two yellows in one match: do they count towards the three?        | no                                    |
| Q21 | Group: does one awarded result cancel all matches of that team?   | yes (by čl. 6.13)                     |
