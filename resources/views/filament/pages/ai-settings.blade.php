<x-filament-panels::page>
    @php($summary = $this->overview())
    <x-filament::section heading="OpenAI">
        <dl>
            <dt>Status layanan</dt>
            <dd>{{ $summary['active'] && $summary['configured'] ? 'Aktif' : 'Belum aktif' }}</dd>
            <dt>Kunci API</dt>
            <dd>{{ $summary['configured'] ? '•••••••• (tersimpan)' : 'Belum tersedia' }}</dd>
            <dt>Permintaan hari ini</dt>
            <dd>{{ $summary['today'] }} total · {{ $summary['succeeded'] }} berhasil · {{ $summary['failed'] }} gagal</dd>
        </dl>
    </x-filament::section>
    <x-filament::section heading="Penggunaan AI per guru">
        @php($usage = $this->teacherUsage())
        <p>Tujuh hari kalender terakhir. Total token hanya mencakup permintaan yang dilaporkan OpenAI. Estimasi memakai tarif standar model yang dikonfigurasi saat ini, hanya untuk permintaan dengan kedua hitungan token. Angka ini bukan tagihan OpenAI dan belum memperhitungkan diskon cache.</p>
        <table>
            <thead><tr>
                <th scope="col">Guru</th><th scope="col">Permintaan</th><th scope="col">Gagal</th>
                <th scope="col">Token masuk</th><th scope="col">Token keluar</th><th scope="col">Latensi rata-rata</th><th scope="col">Estimasi biaya</th>
            </tr></thead>
            <tbody>
                @forelse ($usage as $row)
                    <tr>
                        <th scope="row">{{ $row->name }}</th>
                        <td>{{ $row->request_count }}</td><td>{{ $row->failures }}</td>
                        <td>{{ $row->input_total === null ? 'Tidak dilaporkan' : "$row->input_total ($row->input_count/$row->request_count permintaan)" }}</td>
                        <td>{{ $row->output_total === null ? 'Tidak dilaporkan' : "$row->output_total ($row->output_count/$row->request_count permintaan)" }}</td>
                        <td>{{ $row->average_latency_ms === null ? 'Belum tersedia' : round($row->average_latency_ms).' ms' }}</td>
                        <td>{{ $row->estimated_usd === null ? 'Belum tersedia' : 'US$'.number_format($row->estimated_usd, 6, '.', '')." ($row->priced_count/$row->request_count permintaan)" }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7">Belum ada penggunaan AI oleh guru dalam periode ini.</td></tr>
                @endforelse
            </tbody>
        </table>
        {{ $usage->links() }}
    </x-filament::section>
</x-filament-panels::page>
