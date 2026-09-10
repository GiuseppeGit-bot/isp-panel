@if (is_array($trend) && $trend !== [])
    <section class="analytics-section historical-trend">
        <h2>Andamento storico</h2>
        <table>
            <thead>
                <tr>
                    <th>Indicatore</th>
                    <th>Valori disponibili</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($trend as $metric => $points)
                    <tr>
                        <td>{{ str_replace('_', ' ', $metric) }}</td>
                        <td>{{ collect($points)->map(fn ($point): string => ($point['period_start'] ?? 'Periodo').': '.$point['value'])->implode(' · ') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
@endif
