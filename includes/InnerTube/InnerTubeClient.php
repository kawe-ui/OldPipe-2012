<?php
declare(strict_types=1);

namespace OldPipe\InnerTube;

use OldPipe\Auth\AuthManager;
use OldPipe\Network\NetworkClient;

final class InnerTubeClient
{
    public const CLIENT_WEB = 'WEB';
    public const CLIENT_TVHTML5 = 'TVHTML5';

    private const API_KEY = 'AIzaSyAO_FJ2SlqU8Q4STEHLGCilw_Y9_11qcW8';
    private const BASE_URL = 'https://www.youtube.com/youtubei/v1/';
    private const ORIGIN = 'https://www.youtube.com';

    private NetworkClient $network;
    private ?AuthManager $auth;
    private string $clientName;
    private string $clientVersion;
    private string $hl;
    private string $gl;

    public function __construct(
        ?NetworkClient $network = null,
        ?AuthManager $auth = null,
        string $clientName = self::CLIENT_WEB,
        string $clientVersion = '',
        string $hl = 'en',
        string $gl = 'US'
    ) {
        $this->network = $network ?? NetworkClient::fromConfig();
        $this->auth = $auth;
        $this->clientName = $clientName;
        $this->hl = $hl;
        $this->gl = $gl;

        if ($clientVersion !== '') {
            $this->clientVersion = $clientVersion;
        } else {
            $this->clientVersion = $this->defaultVersionForClient($clientName);
        }
    }

    public static function tvhtml5(?NetworkClient $network = null, ?AuthManager $auth = null): self
    {
        return new self($network, $auth, self::CLIENT_TVHTML5, '7.20190308');
    }

    public static function web(?NetworkClient $network = null, ?AuthManager $auth = null): self
    {
        return new self($network, $auth, self::CLIENT_WEB, '2.20260709.01.00');
    }

    public function post(string $endpoint, array $payload = []): ?array
    {
        $payload['context'] = $this->buildContext();

        $url = self::BASE_URL . ltrim($endpoint, '/') . '?key=' . self::API_KEY . '&prettyPrint=false';

        $headers = [
            'Content-Type' => 'application/json',
            'X-YouTube-Client-Name' => $this->clientNameId(),
            'X-YouTube-Client-Version' => $this->clientVersion,
            'X-Origin' => self::ORIGIN,
        ];

        $cookies = [];
        if ($this->auth !== null && $this->auth->shouldAuth()) {
            $authHeaders = $this->auth->authHeaders();
            foreach ($authHeaders as $k => $v) {
                $headers[$k] = $v;
            }
            $cookies = $this->auth->getJar()->all();
        }

        $response = $this->network->postJson($url, $payload, $headers, $cookies);

        if (!$response->isSuccess()) {
            return null;
        }

        return $response->json();
    }

    public function player(string $videoId, bool $racyCheckOk = true, bool $contentCheckOk = true): ?array
    {
        return $this->post('player', [
            'videoId' => $videoId,
            'racyCheckOk' => $racyCheckOk,
            'contentCheckOk' => $contentCheckOk,
        ]);
    }

    public function next(string $videoId, ?string $continuation = null, ?string $playlistId = null): ?array
    {
        $payload = [];
        if ($continuation !== null && $continuation !== '') {
            $payload['continuation'] = $continuation;
        } else {
            $payload['videoId'] = $videoId;
            if ($playlistId !== null && $playlistId !== '') {
                $payload['playlistId'] = $playlistId;
            }
        }
        return $this->post('next', $payload);
    }

    public function browse(string $browseId, ?string $params = null): ?array
    {
        $payload = ['browseId' => $browseId];
        if ($params !== null && $params !== '') {
            $payload['params'] = $params;
        }
        return $this->post('browse', $payload);
    }

    public function search(string $query): ?array
    {
        return $this->post('search', ['query' => $query]);
    }

    public function guide(): ?array
    {
        return $this->post('guide', []);
    }

    public function accountMenu(): ?array
    {
        return $this->post('account/account_menu', [
            'deviceTheme' => 'DEVICE_THEME_SUPPORTED',
            'userInterfaceTheme' => 'USER_INTERFACE_THEME_LIGHT',
        ]);
    }

    private function buildContext(): array
    {
        $client = [
            'hl' => $this->hl,
            'gl' => $this->gl,
            'clientName' => $this->clientName,
            'clientVersion' => $this->clientVersion,
            'originalUrl' => self::ORIGIN,
            'platform' => $this->clientName === self::CLIENT_TVHTML5 ? 'TV' : 'DESKTOP',
            'utcOffsetMinutes' => 0,
        ];

        if ($this->clientName === self::CLIENT_TVHTML5) {
            $client['clientScreen'] = 'WATCH';
            $client['browserName'] = 'TVHTML5';
        }

        return ['client' => $client];
    }

    private function defaultVersionForClient(string $name): string
    {
        return match ($name) {
            self::CLIENT_TVHTML5 => '7.20190308',
            self::CLIENT_WEB => '2.20260709.01.00',
            default => '2.20260709.01.00',
        };
    }

    private function clientNameId(): string
    {
        return match ($this->clientName) {
            self::CLIENT_TVHTML5 => '7',
            self::CLIENT_WEB => '1',
            'ANDROID' => '3',
            'IOS' => '5',
            default => '1',
        };
    }
}