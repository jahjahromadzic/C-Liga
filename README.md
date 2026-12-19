# C-Liga

League management software for the C-Liga, an amateur futsal tournament league in Una-Sana Canton, Bosnia and Herzegovina. The league plays a season of separate tournaments; points from each tournament count toward the season standings and the finals. The software is being built for real use from the 2027 season.

**Status:** development starts in December 2026. This README describes the planned scope.

## What it will do

- **Seasons and tournaments** — each season keeps its own rules (points, fees, limits) and its tournaments, groups and match schedule.
- **Teams and players** — team registration per tournament, player rosters, and players moving between tournaments.
- **Match results** — final scores, scorers and yellow/red cards, entered after each match or from the paper report after the tournament.
- **Standings and statistics** — tournament points, season standings toward the finals, top scorers and best individuals, calculated from the results.
- **Discipline** — suspensions that follow from cards, and point adjustments decided by the league.
- **League finances** — registration fees and fines owed by teams, players and officials, with their payment status.
- **Approval** — a tournament counts toward the season standings only after the league administrator approves it.

## Roles

| Role                | Access                                                                                  |
| ------------------- | --------------------------------------------------------------------------------------- |
| Administrator       | Full access: seasons, rules, approvals, finances, every tournament                      |
| Tournament delegate | One tournament: registers teams and players, enters every match result, scorer and card |
| Guest               | Public, read-only: schedule, results, standings and top scorers                         |

## Planned tech stack

- Backend: PHP, Laravel
- Frontend: Blade, React or Angular (to be decided)
- Database: PostgreSQL
- Docker

## Roadmap

- [ ] Database design and entity-relationship diagram
- [ ] Laravel project with PostgreSQL in Docker
- [ ] Authentication with administrator and delegate roles
- [ ] Seasons, tournaments, teams and players
- [ ] Match result entry for delegates
- [ ] Tournament approval and season standings
- [ ] Discipline and finances
- [ ] Public pages for results, standings and scorers
