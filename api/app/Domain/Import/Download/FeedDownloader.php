<?php

namespace App\Domain\Import\Download;

use App\Domain\Import\Enums\ImportType;
use App\Domain\Supply\Models\SupplierFeed;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Feed'i indirir (ETag / Last-Modified destekli), gzip'leyip arşivler.
 * Arşiv: {disk}/{supplier_id}/{Y-m-d}/{His}-{type}.xml.gz
 */
class FeedDownloader
{
    public function download(SupplierFeed $feed, ImportType $type): DownloadResult
    {
        $url = trim($feed->url);
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $tmp = tempnam(sys_get_temp_dir(), 'feed_');

        if ($scheme === 'file') {
            if (! config('import.allow_file_urls')) {
                throw new RuntimeException('file:// feed adresine bu ortamda izin yok');
            }
            $path = substr($url, 7);
            if (! is_file($path) || ! copy($path, $tmp)) {
                throw new RuntimeException("Dosya okunamadı: {$path}");
            }
            $etag = $lastModified = null;
        } elseif (in_array($scheme, ['http', 'https'], true)) {
            $headers = ['Accept' => 'application/xml, text/xml, */*'];
            // Koşullu istek yalnızca full sync için: stok senkronu her zaman taze veri ister
            if ($type === ImportType::Full) {
                $headers = array_filter($headers + [
                    'If-None-Match' => $feed->etag,
                    'If-Modified-Since' => $feed->last_modified,
                ]);
            }

            $response = Http::timeout(config('import.http_timeout'))
                ->connectTimeout(20)
                ->retry(2, 2000, throw: false)
                ->withHeaders($headers)
                ->withOptions(['sink' => $tmp])
                ->get($url);

            if ($response->status() === 304) {
                @unlink($tmp);

                return new DownloadResult(notModified: true, etag: $feed->etag, lastModified: $feed->last_modified);
            }
            if (! $response->successful()) {
                @unlink($tmp);
                throw new RuntimeException("Feed indirilemedi: HTTP {$response->status()}");
            }
            $etag = $response->header('ETag') ?: null;
            $lastModified = $response->header('Last-Modified') ?: null;
        } else {
            throw new RuntimeException("Desteklenmeyen feed adresi: {$scheme}");
        }

        $bytes = (int) filesize($tmp);
        if ($bytes === 0) {
            @unlink($tmp);
            throw new RuntimeException('Feed boş döndü');
        }

        $archivePath = $this->archive($feed, $type, $tmp);

        return new DownloadResult(false, $tmp, $archivePath, $etag, $lastModified, $bytes);
    }

    private function archive(SupplierFeed $feed, ImportType $type, string $file): string
    {
        $path = sprintf('%d/%s/%s-%s.xml.gz', $feed->supplier_id, now()->format('Y-m-d'), now()->format('His'), $type->value);

        $gz = tempnam(sys_get_temp_dir(), 'feedgz_');
        $in = fopen($file, 'rb');
        $out = gzopen($gz, 'wb6');
        while (! feof($in)) {
            gzwrite($out, fread($in, 1 << 20));
        }
        fclose($in);
        gzclose($out);

        $stream = fopen($gz, 'rb');
        Storage::disk(config('import.archive_disk'))->writeStream($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
        @unlink($gz);

        return $path;
    }
}
