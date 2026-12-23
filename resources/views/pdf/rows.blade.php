{{-- Label on the left, value on the right. --}}
<table class="rows">
    @foreach ($rows as $row)
        <tr>
            <td class="label">{{ $row['label'] }}</td>
            <td class="value {{ $row['value'] === null ? 'none' : '' }}">{{ $row['value'] ?? 'nije upisano' }}</td>
        </tr>
    @endforeach
</table>
