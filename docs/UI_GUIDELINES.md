# UI guidelines — delegate and admin

The people using the delegate panel and the admin panel are mostly middle-aged league officials,
not IT users. Simplicity comes before features. Every screen of those two panels is checked
against this list.

Public pages (guests, players, sponsors) are not bound by the "General" rules below: they get a
normal modern website design with richer layouts, sharing only the league's visual identity
from "Look".

## Brand

Logo: `resources/brand/c-liga-logo-original.png` (original, 1417 px), `public/images/c-liga-logo.png` (512 px for the web).
The logo is used as it is; it is never recoloured or redrawn.

Colours taken from the logo: green `#93D250`, blue `#0000FF`, black.
The pure logo colours are too loud for large areas of a screen, so the UI uses calmer shades
of the same two colours:

| Token         | Colour    | Use                                               |
| ------------- | --------- | ------------------------------------------------- |
| `league`      | `#93D250` | main buttons (black text), active step, big score |
| `league-mist` | `#E6F5D6` | what matters now: the next step, a chosen row     |
| `coal`        | `#101410` | headers, titles of lists, chosen option, text     |
| `fog`         | `#EFF2EC` | page background, with white cards on it           |
| `royal`       | `#1B1BD6` | links                                             |
| `leaf`        | `#2F5F0E` | small green text (readable contrast)              |
| `dim`         | `#565D56` | less important text                               |

The admin panel (Filament) still has its own theme.

Status colours stay separate from the brand: finished = green, next = amber, needs attention = red.

The logo is a raster image. If the league has the original vector file (SVG, AI, PDF), it should
replace it, so it stays sharp at every size.

## General

- Delegate panel: a screen is as tall as the window (`components/delegate/screen.tsx`). The header,
  the choices and the main button stay in place; only the list (teams, matches, players) scrolls.
  Long screens are split into tabs. The whole page scrolls only on very low windows.
- One task per screen. The screen says what to do next in plain Bosnian ("Potvrdi ekipe koje su došle").
- Normal text sizes. Simplicity comes from clear layout and few choices, not from large type.
- Buttons and fields large enough to tap comfortably on a phone (standard ~44 px touch size).
- Words from the tournament, never technical terms: "Izvuci parove", not "Generiši raspored";
  "Ekipa prolazi bez igranja", not "bye".
- Few fields, sensible defaults filled in. Optional things are hidden behind "Više opcija".
- Every action that changes results asks once in plain words ("Završiti utakmicu 3:1 za Gata?").
  Mistakes can be fixed: a finished match can be reopened until the tournament is submitted.
- Clear feedback after every action (green message), errors say what to do, not what went wrong
  in the code.
- No hidden gestures (swipe, long press). Everything is a visible button.

## Look

Simple does not mean plain. The app has to look finished and modern, so the league is proud to show
it to teams and sponsors.

- One visual identity for the delegate panel, the admin panel and the public pages: the league's
  logo and colours, one font, the same buttons, cards and spacing everywhere (shadcn/ui components,
  Filament theme with the same colours and font).
- Calm layout with plenty of space; colour is used for meaning (green finished, amber next,
  red needs attention), not for decoration.
- High contrast, so it can be read on a phone in a bright outdoor court or a dark hall.
- Team names and results are the biggest things on the screen; the bracket and tables are drawn
  as clear visuals, not as raw lists.
- Small touches that make it feel alive: smooth transitions, a short highlight when a result appears.
  Nothing that slows the delegate down.
- Public pages (table, scorers, bracket, schedule) look best of all: that is what sponsors and
  players see. They follow ordinary modern web design.

## Public pages (React, phone first)

Code: `pages/guest/*`, frame `components/guest/page.tsx`, data `app/League/TournamentPage.php` and
`SeasonPage.php`.

- White cards on a light green-grey page, black header (`coal`), league green for what matters now.
  Font Onest. Always light.
- Title first, search under it, then tabs. Search also works without č, ć, š, ž and đ.
- The league table is the main thing on the home page (an earlier season until the new one has a
  table). Laptop: the tournament being played in one line above it, scorers and next tournaments
  on the right. Phone: table or scorers in one panel, the match on the pitch just above the menu.
- Phone: menu at the bottom (Početna, Turniri, Strijelci, Ekipe). Laptop: menu at the top.
- A page that is not in the menu (one tournament, one player) has a back arrow next to its title. It
  leads to where the visitor came from (`lib/visits.ts`), or one level up when he opened a link.
- A guest marks up to three teams with a star. They are remembered in his browser, without an
  account. The home page and the tournament page show the one that plays first; the others open
  under it.
- Scorers of the season are listed without a team, as in the league's Bilten: a player may play for
  another team at the next tournament. The scorers of one tournament have a team.
- As in the delegate panel, only the list scrolls, never the whole page (`Panels`, `Panel` and
  `Block` in `components/guest/cards.tsx`). Panels next to each other are equally high. On a phone
  they are one under another and the area between the title and the menu scrolls.

## Delegate panel (React, phone and laptop)

- Same look as the public pages: black header, white cards, font Onest. The main button is always
  green and there is one per screen.
- The first screen ("Moji turniri") shows the tournament being played and the one thing to do next
  ("Počni utakmicu", "Idi na žrijeb", "Idi na predaju"). `app/League/TournamentDay.php` decides
  what that is. When nothing is being played, it shows the first tournament that comes.
  Under it are the matches around the one played now (before the draw: the teams), how many are
  played, entry fees and unpaid fines, and the other tournaments. Empty lists are left out, and
  cards are only as high as their content, so no large empty areas.
- A signed-in delegate has his own main menu, on the public pages too: Moji turniri, Tabela,
  Strijelci, Ekipe (`components/guest/menu.tsx`).

- Used on a phone or on a laptop at the table. Every screen works well on both: one column on
  the phone, the same steps with more room on the laptop (e.g. matches list beside the result form).
- On a laptop everything works with the keyboard too: Tab moves through fields, Enter confirms,
  score fields accept typed numbers as well as the + / − buttons.
- The tournament day is a fixed sequence of steps:
    1. Ekipe (confirm who came, add a team)
    2. Igrači (roster: "Preuzmi spisak s prošlog turnira", search, add)
    3. Žrijeb (random or physical, one round at a time)
    4. Utakmice (next match on top, enter result and scorers)
    5. Uplate (entry fees and fines, any time)
    6. Predaj turnir
- The current step is highlighted; finished steps show a tick.
- Result entry: two score counters (+ / −, or type the number), scorers chosen by clicking the
  player's name.
- Sports halls often have a weak signal: entries are saved as soon as possible and the screen
  shows clearly whether something is saved or still waiting.

## Admin panel (Filament)

- The menu shows only what the admin uses; rarely used things are grouped under "Administracija".
- Bosnian labels everywhere, the same words as in the Propozicije.
- Tables show only the important columns; details open on click.
- The approval screen shows the result table before the admin clicks "Odobri".

## Check

Before the season, a real delegate and an admin from the league try the panels on their own
phones/computers without help. Whatever they get stuck on is changed.
