<div>
    <p>20 permintaan terbaru. Buka ulang untuk memperbarui status.</p>
    <ul>
        @forelse ($runs as $run)
            <li>
                <strong>{{ $run->topic }}</strong> —
                {{ match ($run->status) {
                    'ready' => 'Draf tersedia di daftar materi',
                    'processing' => 'Diproses',
                    'failed' => 'Gagal',
                    default => 'Menunggu',
                } }}
                @if ($run->error !== null)
                    <p>{{ $run->error }}</p>
                @endif
            </li>
        @empty
            <li>Belum ada permintaan.</li>
        @endforelse
    </ul>
</div>
