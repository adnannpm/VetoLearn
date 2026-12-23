<div>
    @if ($assessment->remediation_status !== null)
        <x-filament::section heading="Rekomendasi AI">
            @if ($assessment->remediation_status === 'ready' && $assessment->remediation_result !== null)
                @php($result = $assessment->remediation_result)
                <p>Saran untuk ditinjau guru. Berdasarkan {{ $result['attempt_count'] }} percobaan dari {{ $result['student_count'] }} siswa saat permintaan diproses.</p>
                <p><strong>Remedial:</strong> {{ $result['remedial'] }}</p>
                <p><strong>Pengayaan:</strong> {{ $result['enrichment'] }}</p>
            @elseif ($assessment->remediation_status === 'failed')
                <p>{{ $assessment->remediation_error }}</p>
            @else
                <p>Rekomendasi sedang disiapkan. Buka ulang analisis untuk memperbarui status.</p>
            @endif
        </x-filament::section>
    @endif
    <p>{{ $report['count'] }} percobaan dengan nilai dirilis. Percobaan ulang dihitung terpisah.</p>
    @if ($report['count'] > 0)
        <p>Rata-rata: {{ number_format($report['average'], 1, ',', '.') }}%</p>
        <x-filament::section heading="Distribusi nilai">
            <ul>
                @foreach ($report['distribution'] as $range => $count)
                    <li>{{ $range }}%: {{ $count }} percobaan</li>
                @endforeach
            </ul>
        </x-filament::section>
        <x-filament::section heading="Analisis per soal">
            <ol>
                @foreach ($report['items'] as $item)
                    <li>
                        <strong>{{ $item['prompt'] }}</strong>
                        @if ($item['count'] > 0)
                            — rata-rata {{ number_format($item['average'], 1, ',', '.') }}%;
                            skor penuh {{ $item['full_credit'] }}/{{ $item['count'] }}.
                        @else
                            — belum ada nilai.
                        @endif
                    </li>
                @endforeach
            </ol>
        </x-filament::section>
    @else
        <p>Rilis nilai untuk melihat distribusi dan analisis per soal.</p>
    @endif
</div>
