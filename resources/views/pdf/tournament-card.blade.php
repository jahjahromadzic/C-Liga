{{-- Karton turnira: one A4 page about the tournament, one with all teams. Dompdf knows no flex or grid, so the columns are tables. --}}
@php
    /** @var array<string, mixed> $card TournamentCard::data() */
    /** @var bool $compact smaller, when long names would need a second page */
    // The longest row (biggest win, with two team names) is last and gets the whole width.
    [$left, $right] = array_chunk(array_slice($card['matches'], 0, -1), 6);
    // More teams than this do not fit under each other on one page.
    $teams = count($card['standings']);
    $columns = $teams > 22 ? array_chunk($card['standings'], (int) ceil($teams / 2)) : [$card['standings']];
    $dense = $compact || $teams > 40;
    // The third place is not marked while the admin still has to choose it.
    $marked = $card['thirdPlaceOpen'] ? 2 : 3;
    // The Finale gives no points.
    $withPoints = in_array(true, array_column($card['standings'], 'earns'), true);
@endphp
<!doctype html>
<html lang="bs">
    <head>
        <meta charset="utf-8">
        <title>Karton turnira: {{ $card['name'] }}</title>
        <style>
            {{-- The space at the bottom is for .foot. --}}
            @page { margin: 0 0 44pt; }
            * { box-sizing: border-box; }
            body { margin: 0; font-family: onest, 'DejaVu Sans', sans-serif; font-size: 9.5pt; line-height: 1.05; color: #101410; }
            table { width: 100%; border-collapse: collapse; }
            td { padding: 0; vertical-align: top; }
            h1, h2, p { margin: 0; }
            h2 { font-size: 11.5pt; line-height: 1.2; padding-bottom: 5pt; }

            .head { background: #101410; color: #fff; padding: 20pt 36pt 18pt; }
            .head td { vertical-align: middle; }
            .head h1 { font-size: 23pt; line-height: 1.1; }
            .head p { font-size: 10.5pt; color: #d3dacd; padding-top: 4pt; }
            .number { font-size: 10.5pt; color: #d3dacd; text-align: right; }
            .number b { display: block; font-size: 15pt; color: #93d250; }

            .page { padding: 17pt 36pt 0; }
            .podium { background: #e6f5d6; border-radius: 9pt; padding: 13pt 16pt; }
            .podium td { vertical-align: middle; }
            .winner { font-size: 18pt; font-weight: bold; line-height: 1.15; }
            .muted { color: #565d56; }
            .others td { padding: 2.5pt 0; font-size: 10.5pt; }

            .figures { margin-top: 14pt; }
            .figures td { width: 25%; text-align: center; border-left: 0.75pt solid #d3dacd; }
            .figures td:first-child { border-left: 0; }
            .figures b { display: block; font-size: 23pt; line-height: 1; }

            .section { margin-top: 15pt; }
            .gap { width: 6%; }
            .half { width: 47%; }
            .rows td { padding: 3.6pt 0 3.8pt; border-top: 0.75pt solid #dfe4da; }
            .columns { table-layout: fixed; }
            .rows .label { color: #565d56; white-space: nowrap; }
            .rows .value { text-align: right; font-weight: bold; padding-left: 8pt; }
            .rows .none { font-weight: normal; color: #565d56; }
            .team { font-weight: normal; color: #565d56; }

            .next { page-break-before: always; }
            .standings { font-size: 10.5pt; }
            .standings .top { background: #e6f5d6; }
            .standings .top td { font-weight: bold; }
            .standings td { padding: 5.2pt 0 5.4pt; }
            .standings .place { width: 26pt; text-align: center; color: #565d56; }
            .standings .names td { border-top: 0; padding-top: 0; font-weight: normal; color: #565d56; }
            .standings .value { white-space: nowrap; padding-right: 9pt; }
            .notes { margin-top: 12pt; color: #565d56; line-height: 1.35; }

            .foot { position: fixed; left: 36pt; right: 36pt; bottom: -24pt; border-top: 0.75pt solid #d3dacd; padding-top: 7pt; font-size: 8.5pt; color: #565d56; }
            .draft { color: #101410; font-weight: bold; }

            @if ($dense)
                .standings { font-size: 9.5pt; }
                .standings td { padding: 3pt 0 3.2pt; }
            @endif
            @if ($compact)
                body { font-size: 8.5pt; }
                .head { padding: 14pt 36pt 12pt; }
                .head h1 { font-size: 17pt; }
                .page { padding-top: 12pt; }
                .podium { padding: 8pt 14pt; }
                .winner { font-size: 15pt; }
                .others td { font-size: 9pt; padding: 1.5pt 0; }
                .figures { margin-top: 10pt; }
                .figures b { font-size: 18pt; }
                .section { margin-top: 10pt; }
                .rows td { padding: 2.6pt 0 2.8pt; }
            @endif
        </style>
    </head>
    <body>
        {{-- Fixed, so it is on both pages. --}}
        <div class="foot">
            <table>
                <tr>
                    <td class="{{ $card['draft'] ? 'draft' : '' }}">{{ $card['status'] }}</td>
                    <td style="text-align: right;">Malonogometna C-Liga</td>
                </tr>
            </table>
        </div>

        <div class="head">
            <table>
                <tr>
                    <td style="width: 66pt;"><img src="{{ $logo }}" alt="" style="width: 52pt; height: 52pt;"></td>
                    <td>
                        <h1>{{ $card['name'] }}</h1>
                        <p>{{ $card['location'] }}, {{ $card['dates'] }}</p>
                    </td>
                    <td class="number" style="width: 90pt;"><b>{{ $card['title'] }}</b>sezona {{ $card['season'] }}.</td>
                </tr>
            </table>
        </div>

        <div class="page">
            <div class="podium">
                <table>
                    <tr>
                        <td>
                            <p class="muted">Pobjednik turnira</p>
                            <p class="winner">{{ $card['podium'][0] ?? '' }}</p>
                            @if ($card['final'])
                                <p class="muted" style="padding-top: 3pt;">Finale: {{ $card['final'] }}</p>
                            @endif
                        </td>
                        <td style="width: 38%; padding-left: 16pt;">
                            <table class="others">
                                @foreach (array_slice($card['podium'], 1) as $team)
                                    <tr>
                                        <td class="muted" style="width: 54pt;">{{ $loop->iteration + 1 }}. mjesto</td>
                                        <td><b>{{ $team }}</b></td>
                                    </tr>
                                @endforeach
                                @if ($card['thirdPlaceOpen'])
                                    <tr>
                                        <td class="muted" style="width: 54pt;">3. mjesto</td>
                                        <td>{{ implode(' ili ', $card['thirdPlaceOpen']) }}, bira admin</td>
                                    </tr>
                                @endif
                            </table>
                        </td>
                    </tr>
                </table>
            </div>

            <table class="figures">
                <tr>
                    @foreach ($card['figures'] as $figure)
                        <td><b>{{ $figure['value'] }}</b><span class="muted">{{ $figure['label'] }}</span></td>
                    @endforeach
                </tr>
            </table>

            <div class="section">
                <h2>Najbolji na turniru</h2>
                <table class="rows">
                    @foreach ($card['awards'] as $award)
                        <tr>
                            <td class="muted" style="width: 30%;">{{ $award['label'] }}</td>
                            @if ($award['value'] === null)
                                <td class="muted">nije izabrano</td>
                            @else
                                <td><b>{{ $award['value'] }}</b>@if ($award['detail'])<span class="team">, {{ $award['detail'] }}</span>@endif</td>
                            @endif
                        </tr>
                    @endforeach
                </table>
            </div>

            <div class="section">
                <h2>Utakmice</h2>
                <table class="columns">
                    <tr>
                        <td class="half">@include('pdf.rows', ['rows' => $left])</td>
                        <td class="gap"></td>
                        <td class="half">@include('pdf.rows', ['rows' => $right])</td>
                    </tr>
                </table>
                @include('pdf.rows', ['rows' => array_slice($card['matches'], -1)])
            </div>

            <table class="section columns">
                <tr>
                    <td class="half">
                        <h2>Službena lica</h2>
                        @include('pdf.rows', ['rows' => $card['people']])
                    </td>
                    <td class="gap"></td>
                    <td class="half">
                        <h2>Novac</h2>
                        @include('pdf.rows', ['rows' => $card['money']])
                        @if ($card['extras'])
                            <h2 style="padding-top: 14pt;">Dodatni sadržaj</h2>
                            <p>{{ $card['extras'] }}</p>
                        @endif
                    </td>
                </tr>
            </table>
        </div>

        <div class="head next">
            <table>
                <tr>
                    <td>
                        <h1>Ekipni poredak</h1>
                        <p>{{ $card['name'] }}, {{ $card['dates'] }}</p>
                    </td>
                    <td class="number" style="width: 90pt;"><b>{{ $card['title'] }}</b>sezona {{ $card['season'] }}.</td>
                </tr>
            </table>
        </div>

        <div class="page">
            @if (count($columns) === 1)
                @include('pdf.standings', ['rows' => $columns[0]])
            @else
                <table class="columns">
                    <tr>
                        <td class="half">@include('pdf.standings', ['rows' => $columns[0]])</td>
                        <td class="gap"></td>
                        <td class="half">@include('pdf.standings', ['rows' => $columns[1]])</td>
                    </tr>
                </table>
            @endif
            <div class="notes">
                @foreach ($card['standingsNotes'] as $note)
                    <p>{{ $note }}</p>
                @endforeach
            </div>
        </div>
    </body>
</html>
