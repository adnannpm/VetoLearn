<div>
    <p>Menampilkan hingga 20 versi terbaru. Versi lama hanya dapat dibaca.</p>
    @forelse ($revisions as $revision)
        <x-filament::section :heading="$revision->snapshot['title'] ?? 'Materi'">
            <p>{{ $revision->created_at->format('d/m/Y H:i') }} · {{ $revision->snapshot['status'] ?? 'draft' }}</p>
            <p>{{ $revision->snapshot['description'] ?? '' }}</p>
            @if (filled($revision->snapshot['body'] ?? null))
                <p>{{ strip_tags($revision->snapshot['body']) }}</p>
            @endif
            @if (filled($revision->snapshot['source_url'] ?? null))
                <p>Sumber: {{ $revision->snapshot['source_url'] }}</p>
            @endif
        </x-filament::section>
    @empty
        <p>Belum ada riwayat untuk materi ini.</p>
    @endforelse
</div>
