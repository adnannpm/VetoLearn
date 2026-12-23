<div>
    <p>{{ $total }} siswa terdaftar. @if ($total > 50) Menampilkan 50 nama pertama menurut abjad. @endif</p>
    <ul>
        @forelse ($students as $student)
            <li>{{ $student->name }}@unless ($student->is_active) — akun nonaktif @endunless</li>
        @empty
            <li>Belum ada siswa terdaftar.</li>
        @endforelse
    </ul>
</div>
