@if (is_array($comparison) && $comparison !== [])
    <section class="analytics-section monthly-comparison">
        <h2>Confronto con il mese precedente</h2>
        <table>
            <thead>
                <tr>
                    <th>Indicatore</th>
                    <th>Variazione</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($comparison as $category => $metrics)
                    @foreach ($metrics as $metric => $delta)
                        <tr>
                            <td>{{ str_replace('_', ' ', ucfirst($category).' · '.ucfirst($metric)) }}</td>
                            <td>{{ $delta > 0 ? '+' : '' }}{{ rtrim(rtrim(number_format($delta, 2, ',', '.'), '0'), ',') }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </section>
@endif
