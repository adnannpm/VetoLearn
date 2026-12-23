<?php

namespace App\Services;

use DOMDocument;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class MaterialDocumentExtractor
{
    private const MAX_SECTIONS = 100;

    private const MAX_SECTION_BYTES = 524288;

    private const MAX_TEXT_CHARS = 250000;

    /** @return list<array{reference: string, text: string}> */
    public function extract(string $path): array
    {
        $disk = Storage::disk('local');
        if (! preg_match('~^materials/[A-Za-z0-9_.-]+$~D', $path) || ! $disk->exists($path)) {
            throw new DocumentExtractionException('Lampiran tidak ditemukan.');
        }
        if ($disk->size($path) === 0 || $disk->size($path) > 20 * 1024 * 1024) {
            throw new DocumentExtractionException('Ukuran lampiran kosong atau melebihi 20 MB.');
        }

        $file = $disk->path($path);
        $sections = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf' => $this->pdf($file),
            'pptx' => $this->office($file, true),
            'docx' => $this->office($file, false),
            'ppt' => throw new DocumentExtractionException('Format PPT lama belum dapat diekstrak. Simpan sebagai PPTX.'),
            default => throw new DocumentExtractionException('Format lampiran belum dapat diekstrak.'),
        };

        $chunks = [];
        $length = 0;
        foreach ($sections as $reference => $section) {
            $section = trim($section);
            $length += mb_strlen($section);
            if ($length > self::MAX_TEXT_CHARS) {
                throw new DocumentExtractionException('Teks lampiran melebihi batas ekstraksi.');
            }
            foreach (mb_str_split($section, 1500) as $text) {
                $chunks[] = ['reference' => $reference, 'text' => $text];
            }
        }

        if ($chunks === []) {
            throw new DocumentExtractionException('Tidak ada teks yang dapat diekstrak. Dokumen hasil pindai memerlukan OCR.');
        }

        return $chunks;
    }

    /** @return array<string, string> */
    private function pdf(string $file): array
    {
        $limit = self::MAX_SECTIONS + 1;
        $result = Process::timeout(20)->run(['pdftotext', '-f', '1', '-l', (string) $limit, '-enc', 'UTF-8', $file, '-']);
        if ($result->failed()) {
            $error = strtolower($result->errorOutput());
            throw new DocumentExtractionException(match (true) {
                $result->exitCode() === 127 => 'Ekstraktor PDF belum tersedia pada server.',
                str_contains($error, 'password') => 'PDF terenkripsi. Gunakan salinan tanpa kata sandi.',
                default => 'PDF rusak atau tidak didukung.',
            });
        }

        $pages = explode("\f", str_ends_with($result->output(), "\f") ? substr($result->output(), 0, -1) : $result->output());
        if (count($pages) > self::MAX_SECTIONS) {
            throw new DocumentExtractionException('PDF melebihi batas 100 halaman.');
        }

        $sections = [];
        foreach ($pages as $index => $page) {
            $sections['Halaman '.($index + 1)] = $page;
        }

        return $sections;
    }

    /** @return array<string, string> */
    private function office(string $file, bool $presentation): array
    {
        $archive = new ZipArchive;
        $result = $archive->open($file, ZipArchive::RDONLY);
        if ($result !== true) {
            throw new DocumentExtractionException('Arsip dokumen rusak, terenkripsi, atau tidak didukung.');
        }
        try {
            if ($archive->numFiles > 10000) {
                throw new DocumentExtractionException('Struktur arsip dokumen melebihi batas ekstraksi.');
            }
            $parts = $presentation ? [] : [1 => 'word/document.xml'];
            if ($presentation) {
                for ($index = 0; $index < $archive->numFiles; $index++) {
                    $name = $archive->getNameIndex($index);
                    if ($name !== false && preg_match('~^ppt/slides/slide([1-9][0-9]{0,5})\.xml$~D', $name, $match)) {
                        $parts[(int) $match[1]] = $name;
                    }
                }
                if (count($parts) > self::MAX_SECTIONS) {
                    throw new DocumentExtractionException('Presentasi melebihi batas 100 slide.');
                }
                ksort($parts);
            }

            $sections = [];
            $totalBytes = 0;
            foreach ($parts as $number => $part) {
                $info = $archive->statName($part);
                if ($info === false || $info['encryption_method'] !== ZipArchive::EM_NONE) {
                    throw new DocumentExtractionException('Bagian dokumen hilang atau terenkripsi.');
                }
                $totalBytes += $info['size'];
                if ($info['size'] > self::MAX_SECTION_BYTES || $totalBytes > 8 * 1024 * 1024) {
                    throw new DocumentExtractionException('Bagian dokumen melebihi batas ekstraksi.');
                }
                $xml = $archive->getFromName($part, self::MAX_SECTION_BYTES + 1);
                $document = new DOMDocument;
                if ($xml === false || ! mb_check_encoding($xml, 'UTF-8') || str_contains($xml, "\0") || str_contains($xml, '<!DOCTYPE')
                    || ! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $document->doctype !== null) {
                    throw new DocumentExtractionException('Struktur XML dokumen tidak valid.');
                }
                $namespace = $presentation
                    ? 'http://schemas.openxmlformats.org/drawingml/2006/main'
                    : 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
                $texts = [];
                foreach ($document->getElementsByTagNameNS($namespace, 't') as $node) {
                    $texts[] = $node->textContent;
                }
                $sections[$presentation ? 'Slide '.$number : 'Dokumen'] = implode(' ', $texts);
            }

            return $sections;
        } finally {
            $archive->close();
        }
    }
}
