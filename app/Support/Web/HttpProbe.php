<?php

namespace App\Support\Web;

use App\Support\Dns\HostName;
use App\Support\Dns\PublicResolver;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\UriInterface;

/**
 * Asks a site for its front page (Faz 16). HTTPS is tried first, plain HTTP when no connection
 * can be made. Unlike the other lookups, a site that does not answer is an answer: it comes back
 * as "down" with the reason, and only a host name that cannot be asked returns null. The
 * certificate is not verified here (the SSL check owns that), so an expired one does not make a
 * site look down.
 *
 * Addresses come from {@see PublicResolver}; the server's own resolver is used only when neither
 * public one can be reached (G-19.3). Redirects are followed here, not by the HTTP client, so
 * that every host on the way is resolved the same way.
 */
class HttpProbe
{
    private const int MAX_REDIRECTS = 5;

    public function __construct(private readonly PublicResolver $resolver = new PublicResolver) {}

    public function probe(string $host): ?ProbeResult
    {
        $host = HostName::normalize($host);

        if ($host === null) {
            return null;
        }

        $reason = null;
        $addresses = [];

        foreach (['https', 'http'] as $scheme) {
            try {
                return $this->follow(new Uri("{$scheme}://{$host}/"), $addresses);
            } catch (ConnectionException|TransferException $exception) {
                $reason = mb_substr($exception->getMessage(), 0, 255);
            }
        }

        return new ProbeResult(false, null, $reason);
    }

    /**
     * @param  array<string, list<string>|null>  $addresses  answers already given in this probe, by host
     */
    private function follow(UriInterface $url, array &$addresses): ProbeResult
    {
        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            $host = $url->getHost();
            $options = ['allow_redirects' => false];

            if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) === false) {
                if (! array_key_exists($host, $addresses)) {
                    $addresses[$host] = $this->resolver->addresses($host);
                }

                if ($addresses[$host] === []) {
                    return new ProbeResult(false, null, __('domain_check.probe.not_found', ['host' => $host]));
                }

                if ($addresses[$host] !== null) {
                    $port = $url->getPort() ?? ($url->getScheme() === 'https' ? 443 : 80);
                    $options['curl'] = [CURLOPT_RESOLVE => ["{$host}:{$port}:".implode(',', $addresses[$host])]];
                }
            }

            $response = $this->get($url, $options);
            $next = $this->redirectTarget($url, $response);

            if ($next === null) {
                $status = $response->status();

                return new ProbeResult($status < 500, $status, $status < 500 ? null : "HTTP {$status}");
            }

            $url = $next;
        }

        return new ProbeResult(false, null, __('domain_check.probe.too_many_redirects'));
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function get(UriInterface $url, array $options): Response
    {
        return Http::timeout(10)
            ->connectTimeout(5)
            ->withoutVerifying()
            ->withUserAgent('MusteriTakip-SiteCheck/1.0')
            ->withOptions($options)
            ->get((string) $url);
    }

    private function redirectTarget(UriInterface $url, Response $response): ?UriInterface
    {
        $location = $response->header('Location');

        if (! in_array($response->status(), [301, 302, 303, 307, 308], true) || $location === '') {
            return null;
        }

        $target = UriResolver::resolve($url, new Uri($location));

        return in_array($target->getScheme(), ['http', 'https'], true) && $target->getHost() !== '' ? $target : null;
    }
}
