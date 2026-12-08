<?php

namespace App\Domain\Catalog\Images;

use GuzzleHttp\Psr7\Uri;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\UriInterface;

/** Tedarikçi görselini indirir; boyut sınırı ve iç ağ (SSRF) koruması ile. */
class ImageFetcher
{
    public function fetch(string $url): string
    {
        $this->assertAllowed(new Uri($url));
        $max = (int) config('images.max_bytes');

        $response = Http::timeout((int) config('images.timeout'))
            ->withUserAgent('GonderbiImageBot/1.0')
            ->withOptions([
                'allow_redirects' => [
                    'max' => 3,
                    'protocols' => ['http', 'https'],
                    'on_redirect' => fn (RequestInterface $req, $res, UriInterface $uri) => $this->assertAllowed($uri),
                ],
                'progress' => function ($total, $downloaded) use ($max) {
                    if ($total > $max || $downloaded > $max) {
                        throw new ImageException('Görsel çok büyük');
                    }
                },
            ])
            ->get($url);

        if ($response->status() === 404 || $response->status() === 410) {
            throw new ImageException("HTTP {$response->status()}");
        }
        $response->throw();

        $body = $response->body();
        if ($body === '' || strlen($body) > $max) {
            throw new ImageException('Boş ya da çok büyük yanıt');
        }

        return $body;
    }

    private function assertAllowed(UriInterface $uri): void
    {
        if (! in_array(strtolower($uri->getScheme()), ['http', 'https'], true) || $uri->getHost() === '') {
            throw new ImageException('Geçersiz görsel adresi');
        }
        if (! config('images.block_private_hosts')) {
            return;
        }

        $host = trim($uri->getHost(), '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if ($ips === []) {
            throw new ImageException('Alan adı çözülemedi');
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new ImageException('İç ağ adresine izin yok');
            }
        }
    }
}
