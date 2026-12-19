{{-- Calculated result shown before the admin approves a tournament. --}}
@php
    /** @var \Illuminate\Support\Collection<int, \App\League\EntryResult> $results */
@endphp

@if ($results->isEmpty())
    <p>Turnir nema prijavljenih ekipa.</p>
@else
    <div style="max-height: 24rem; overflow-y: auto;">
        <table style="width: 100%; border-collapse: collapse; font-size: 0.875rem;">
            <thead>
                <tr style="text-align: left; border-bottom: 1px solid rgba(127, 127, 127, 0.4);">
                    <th style="padding: 0.375rem 0.5rem;">#</th>
                    <th style="padding: 0.375rem 0.5rem;">Ekipa</th>
                    <th style="padding: 0.375rem 0.5rem; text-align: right;">Krugova</th>
                    <th style="padding: 0.375rem 0.5rem; text-align: right;">Gol-razlika</th>
                    <th style="padding: 0.375rem 0.5rem; text-align: right;">Bodovi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($results as $result)
                    <tr style="border-bottom: 1px solid rgba(127, 127, 127, 0.15);">
                        <td style="padding: 0.375rem 0.5rem;">{{ $result->placement }}.</td>
                        <td style="padding: 0.375rem 0.5rem;">
                            {{ $result->entry->team->name }}{{ $result->entry->is_reentry ? '*' : '' }}
                            @if ($result->thirdPlace)
                                <span style="opacity: 0.7;">(3. mjesto)</span>
                            @endif
                            @unless ($result->entry->status->tookPart())
                                <span style="opacity: 0.7;">({{ $result->entry->status->getLabel() }})</span>
                            @endunless
                        </td>
                        <td style="padding: 0.375rem 0.5rem; text-align: right;">{{ $result->roundsWon }}</td>
                        <td style="padding: 0.375rem 0.5rem; text-align: right;">{{ $result->goalDifference() }}</td>
                        <td style="padding: 0.375rem 0.5rem; text-align: right; font-weight: 600;">
                            {{ $result->entry->is_reentry || ! $result->entry->status->tookPart() ? '-' : $result->points }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p style="margin-top: 0.75rem; font-size: 0.8rem; opacity: 0.75;">
        * dodatna prijava (0 bodova). Ako treće mjesto birate ispod, pregled ga pokazuje tek nakon odobravanja.
    </p>
@endif
