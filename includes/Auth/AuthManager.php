<?php
declare(strict_types=1);

namespace OldPipe\Auth;

use OldPipe\Network\NetworkClient;

final class AuthManager
{
    private const ORIGIN = 'https://www.youtube.com';
    private const SESSION_JAR_KEY = 'yt_cookie_jar';
    private const SESSION_USER_KEY = 'yt_cookie_user';
    private const SESSION_ACCOUNT_KEY = 'account';
    private const SESSION_USER_ALIAS = 'user';

    private NetworkClient $network;
    private CookieJar $jar;
    private ?AccountInfo $account = null;
    private bool $resolved = false;

    public function __construct(?NetworkClient $network = null, ?CookieJar $jar = null)
    {
        $this->network = $network ?? NetworkClient::fromConfig();
        $this->jar = $jar ?? CookieJar::fromRequestCookies();
        $this->bootSession();
    }

    public function shouldAuth(): bool
    {
        return $this->jar->has('SAPISID')
            || $this->jar->has('__Secure-3PSID')
            || $this->jar->has('LOGIN_INFO');
    }

    public function getJar(): CookieJar
    {
        return $this->jar;
    }

    public function storeJar(CookieJar $jar): void
    {
        $this->jar = $jar;
        $this->persistJarToSession();
        $this->resolved = false;
        $this->account = null;
    }

    public function clear(): void
    {
        $this->jar = new CookieJar();
        $this->account = null;
        $this->resolved = true;

        if (session_status() === PHP_SESSION_ACTIVE || $this->startSession()) {
            unset(
                $_SESSION[self::SESSION_JAR_KEY],
                $_SESSION[self::SESSION_USER_KEY],
                $_SESSION[self::SESSION_ACCOUNT_KEY],
                $_SESSION[self::SESSION_USER_ALIAS],
                $_SESSION['logged_in'],
                $_SESSION['yt_auth']
            );
            session_write_close();
        }
    }

    public function getAccount(): ?AccountInfo
    {
        if ($this->resolved) {
            return $this->account;
        }

        $this->resolved = true;

        if (!$this->shouldAuth()) {
            $this->account = null;
            return null;
        }

        if (isset($_SESSION[self::SESSION_USER_KEY]) && is_array($_SESSION[self::SESSION_USER_KEY])) {
            $cached = $_SESSION[self::SESSION_USER_KEY];
            $this->account = new AccountInfo(
                (string) ($cached['name'] ?? 'YouTube User'),
                (string) ($cached['email'] ?? ''),
                (string) ($cached['avatar'] ?? '/dynamic/pfp/default.png'),
                (string) ($cached['channelId'] ?? ''),
                (string) ($cached['handle'] ?? ''),
                (string) ($cached['byline'] ?? ''),
                (string) ($cached['gaiaId'] ?? ''),
                (bool) ($cached['hasChannel'] ?? false),
                true,
                is_array($cached['accounts'] ?? null) ? $cached['accounts'] : []
            );
            return $this->account;
        }

        $this->account = $this->fetchAccountFromSwitcher();
        if ($this->account !== null) {
            $this->persistAccountToSession($this->account);
        }

        return $this->account;
    }

    public function isLoggedIn(): bool
    {
        $account = $this->getAccount();
        return $account !== null && $account->isLoggedIn;
    }

    public function authHeaders(): array
    {
        if (!$this->shouldAuth()) {
            return [];
        }

        $headers = [
            'Origin' => self::ORIGIN,
            'Cookie' => $this->jar->toHeader(),
        ];

        $hash = SapisidHash::generate($this->jar, self::ORIGIN);
        if ($hash !== null) {
            $headers['Authorization'] = $hash;
            $headers['X-Origin'] = self::ORIGIN;
        }

        return $headers;
    }

    public function verifyAndLogin(CookieJar $jar): ?AccountInfo
    {
        if (!$jar->hasAuthCookies()) {
            return null;
        }

        $this->storeJar($jar);
        $account = $this->fetchAccountFromSwitcher();

        if ($account === null) {
            $account = $this->fetchAccountFromAccountMenu();
        }

        if ($account === null) {
            return null;
        }

        $this->account = $account;
        $this->resolved = true;
        $this->persistAccountToSession($account);

        return $account;
    }

    private function fetchAccountFromSwitcher(): ?AccountInfo
    {
        $response = $this->network->get(
            self::ORIGIN . '/getAccountSwitcherEndpoint',
            [],
            $this->jar->all()
        );

        if (!$response->isSuccess()) {
            return null;
        }

        $data = $response->jsonWithXssiStrip();
        if ($data === null) {
            return null;
        }

        return $this->parseSwitcherResponse($data);
    }

    private function fetchAccountFromAccountMenu(): ?AccountInfo
    {
        $client = new \OldPipe\InnerTube\InnerTubeClient($this->network, $this);
        $raw = $client->post('account/account_menu', [
            'deviceTheme' => 'DEVICE_THEME_SUPPORTED',
            'userInterfaceTheme' => 'USER_INTERFACE_THEME_LIGHT',
        ]);

        if ($raw === null) {
            return null;
        }

        $name = 'YouTube User';
        $channelId = '';
        $avatar = '/dynamic/pfp/default.png';

        $stack = [$raw];
        while ($stack) {
            $node = array_pop($stack);
            if (!is_array($node)) {
                continue;
            }

            if ($name === 'YouTube User' && isset($node['accountName']['simpleText'])) {
                $name = trim((string) $node['accountName']['simpleText']);
            }
            if ($avatar === '/dynamic/pfp/default.png' && isset($node['accountPhoto']['thumbnails'][0]['url'])) {
                $avatar = (string) $node['accountPhoto']['thumbnails'][0]['url'];
            }
            if ($channelId === '' && isset($node['serviceEndpoint']['browseEndpoint']['browseId'])) {
                $bid = (string) $node['serviceEndpoint']['browseEndpoint']['browseId'];
                if (str_starts_with($bid, 'UC')) {
                    $channelId = $bid;
                }
            }

            foreach ($node as $v) {
                if (is_array($v)) {
                    $stack[] = $v;
                }
            }
        }

        return new AccountInfo(
            $name,
            '',
            $avatar,
            $channelId,
            '',
            '',
            '',
            $channelId !== '',
            true
        );
    }

    private function parseSwitcherResponse(array $json): ?AccountInfo
    {
        $sections = $json['data']['actions'][0]['getMultiPageMenuAction']['menu']
            ['multiPageMenuRenderer']['sections'] ?? null;

        if (!is_array($sections) || $sections === []) {
            return null;
        }

        $googleHeader = $sections[0]['accountSectionListRenderer']['header']['googleAccountHeaderRenderer'] ?? [];
        $channels = [];

        foreach ($sections as $sec) {
            $sl = $sec['accountSectionListRenderer'] ?? null;
            if ($sl === null) {
                continue;
            }

            foreach ($sl['contents'] ?? [] as $group) {
                $renderer = $group['accountItemSectionRenderer'] ?? null;
                if ($renderer === null) {
                    continue;
                }

                $groupEmailRuns = $renderer['header']['accountItemSectionHeaderRenderer']['title']['runs'] ?? [];
                $groupEmail = $groupEmailRuns[0]['text'] ?? '';

                foreach ($renderer['contents'] ?? [] as $it) {
                    if (!isset($it['accountItem'])) {
                        continue;
                    }
                    $channels[] = $this->parseAccountItem($it['accountItem'], (string) $groupEmail);
                }
            }
        }

        $active = null;
        foreach ($channels as $ch) {
            if (!empty($ch['selected'])) {
                $active = $ch;
                break;
            }
        }
        if ($active === null) {
            $active = $channels[0] ?? null;
        }
        if ($active === null) {
            return null;
        }

        return new AccountInfo(
            (string) ($googleHeader['name']['simpleText'] ?? $active['name']),
            (string) ($googleHeader['email']['simpleText'] ?? ''),
            (string) ($active['photo'] ?? '/dynamic/pfp/default.png'),
            (string) ($active['channelId'] ?? ''),
            (string) ($active['handle'] ?? ''),
            (string) ($active['byline'] ?? ''),
            (string) ($active['gaiaId'] ?? ''),
            (bool) ($active['hasChannel'] ?? false),
            true,
            $channels
        );
    }

    private function parseAccountItem(array $account, string $groupEmail): array
    {
        $gaiaId = '';
        $clientCacheKey = '';
        $signinUrl = '';

        foreach ($account['serviceEndpoint']['selectActiveIdentityEndpoint']['supportedTokens'] ?? [] as $token) {
            if (isset($token['pageIdToken']['pageId'])) {
                $gaiaId = $token['pageIdToken']['pageId'];
            }
            if (isset($token['offlineCacheKeyToken']['clientCacheKey'])) {
                $clientCacheKey = $token['offlineCacheKeyToken']['clientCacheKey'];
            }
            if (isset($token['accountSigninToken']['signinUrl'])) {
                $signinUrl = $token['accountSigninToken']['signinUrl'];
            }
        }

        $hasChannel = (bool) ($account['hasChannel'] ?? false);
        $channelId = ($clientCacheKey !== '' && $hasChannel) ? 'UC' . $clientCacheKey : '';

        return [
            'name' => $account['accountName']['simpleText'] ?? '',
            'photo' => $account['accountPhoto']['thumbnails'][0]['url'] ?? '',
            'byline' => $account['accountByline']['simpleText'] ?? '',
            'handle' => $account['channelHandle']['simpleText'] ?? '',
            'channelId' => $channelId,
            'selected' => (bool) ($account['isSelected'] ?? false),
            'hasChannel' => $hasChannel,
            'gaiaId' => $gaiaId,
            'switchUrl' => $signinUrl !== '' ? self::ORIGIN . $signinUrl : '',
            'groupEmail' => $groupEmail,
        ];
    }

    private function bootSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $this->loadJarFromSession();
            return;
        }

        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            if (session_name() !== 'YTSESSID' && session_name() !== 'YT2012SESS') {
                @session_name('YTSESSID');
            }
            @session_set_cookie_params([
                'lifetime' => 86400 * 30,
                'path' => '/',
                'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            @session_start();
            $this->loadJarFromSession();
        }
    }

    private function startSession(): bool
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }
        if (headers_sent()) {
            return false;
        }
        if (session_status() === PHP_SESSION_NONE) {
            @session_name('YTSESSID');
            return @session_start();
        }
        return false;
    }

    private function loadJarFromSession(): void
    {
        if (!empty($_SESSION[self::SESSION_JAR_KEY]) && is_array($_SESSION[self::SESSION_JAR_KEY])) {
            $sessionJar = new CookieJar($_SESSION[self::SESSION_JAR_KEY]);
            if (!$sessionJar->isEmpty()) {
                $this->jar->merge($sessionJar);
            }
        }
    }

    private function persistJarToSession(): void
    {
        if (!$this->startSession()) {
            return;
        }
        $_SESSION[self::SESSION_JAR_KEY] = $this->jar->all();
        session_write_close();
    }

    private function persistAccountToSession(AccountInfo $account): void
    {
        if (!$this->startSession()) {
            return;
        }
        $arr = $account->toArray();
        $_SESSION[self::SESSION_USER_KEY] = $arr;
        $_SESSION[self::SESSION_ACCOUNT_KEY] = $arr;
        $_SESSION[self::SESSION_USER_ALIAS] = $arr;
        $_SESSION['logged_in'] = true;
        $_SESSION[self::SESSION_JAR_KEY] = $this->jar->all();
        session_write_close();
    }
}