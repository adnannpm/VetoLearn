<x-filament-panels::page>
    <x-filament::section heading="Permintaan dalam 7 hari">
        <p>Hanya rute API yang dikenali. Data dihitung per rute dan status HTTP, tanpa identitas siswa atau isi permintaan.</p>
        <table>
            <caption>Ringkasan per rute</caption>
            <thead>
                <tr>
                    <th scope="col">Rute</th>
                    <th scope="col">Permintaan</th>
                    <th scope="col">Respons 4xx</th>
                    <th scope="col">Respons 5xx</th>
                    <th scope="col">Respons 429</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->statistics() as $row)
                    <tr>
                        <th scope="row">{{ $row['route'] }}</th>
                        <td>{{ $row['requests'] }}</td>
                        <td>{{ $row['errors_4xx'] }}</td>
                        <td>{{ $row['errors_5xx'] }}</td>
                        <td>{{ $row['throttled'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">Belum ada permintaan tercatat.</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-filament::section>
</x-filament-panels::page>
