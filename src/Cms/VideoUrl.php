<?php
declare(strict_types=1);

namespace App\Cms;

/**
 * YouTube / Vimeo video links (Phase 06, plan §9). Only the provider and the video id are used:
 * the storefront builds the embed URL itself (youtube-nocookie.com, player.vimeo.com), so no
 * pasted iframe or arbitrary URL ever reaches the page.
 */
final class VideoUrl
{
    public const ORIGINS = [
        'youtube' => 'https://www.youtube-nocookie.com',
        'vimeo' => 'https://player.vimeo.com',
    ];

    /**
     * @param string $url A YouTube or Vimeo link.
     * @return array{provider: string, id: string}|null
     */
    public static function parse(string $url): ?array
    {
        $url = trim($url);
        if (strlen($url) > 300 || !preg_match('#^https://#i', $url)) {
            return null;
        }
        $parts = parse_url($url);
        $host = strtolower((string)($parts['host'] ?? ''));
        $path = (string)($parts['path'] ?? '');
        $host = (string)preg_replace('/^(www\.|m\.)/', '', $host);
        $youtubeId = '[A-Za-z0-9_-]{11}';
        if ($host === 'youtu.be' && preg_match("#^/({$youtubeId})$#", $path, $m)) {
            return ['provider' => 'youtube', 'id' => $m[1]];
        }
        if (in_array($host, ['youtube.com', 'youtube-nocookie.com'], true)) {
            if ($path === '/watch') {
                parse_str((string)($parts['query'] ?? ''), $query);
                $id = $query['v'] ?? null;

                return is_string($id) && preg_match("#^{$youtubeId}$#", $id)
                    ? ['provider' => 'youtube', 'id' => $id]
                    : null;
            }
            if (preg_match("#^/(?:embed|shorts|live)/({$youtubeId})$#", $path, $m)) {
                return ['provider' => 'youtube', 'id' => $m[1]];
            }

            return null;
        }
        if ($host === 'vimeo.com' && preg_match('#^/(\d{1,12})$#', $path, $m)) {
            return ['provider' => 'vimeo', 'id' => $m[1]];
        }
        if ($host === 'player.vimeo.com' && preg_match('#^/video/(\d{1,12})$#', $path, $m)) {
            return ['provider' => 'vimeo', 'id' => $m[1]];
        }

        return null;
    }

    /**
     * @param array{provider: string, id: string} $video Parsed video.
     * @return string Embed URL.
     */
    public static function embed(array $video): string
    {
        return $video['provider'] === 'youtube'
            ? self::ORIGINS['youtube'] . '/embed/' . rawurlencode($video['id']) . '?rel=0'
            : self::ORIGINS['vimeo'] . '/video/' . rawurlencode($video['id']) . '?dnt=1';
    }
}
