{{-- Ekipni poredak: place, team, points. --}}
<table class="rows standings">
    <tr class="names">
        <td class="place"></td>
        <td>Ekipa</td>
        <td class="value">{{ $withPoints ? 'Bodova' : '' }}</td>
    </tr>
    @foreach ($rows as $row)
        <tr class="{{ $row['place'] <= $marked ? 'top' : '' }}">
            <td class="place">{{ $row['place'] }}</td>
            <td class="name">{{ $row['name'] }}</td>
            <td class="value {{ $row['earns'] ? '' : 'none' }}">{{ $row['points'] }}</td>
        </tr>
    @endforeach
</table>
