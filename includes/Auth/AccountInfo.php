<?php
declare(strict_types=1);

namespace OldPipe\Auth;

final class AccountInfo
{
    public string $name;
    public string $email;
    public string $avatar;
    public string $channelId;
    public string $handle;
    public string $byline;
    public string $gaiaId;
    public bool $hasChannel;
    public bool $isLoggedIn;
    public array $accounts;

    public function __construct(
        string $name = 'YouTube User',
        string $email = '',
        string $avatar = '/dynamic/pfp/default.png',
        string $channelId = '',
        string $handle = '',
        string $byline = '',
        string $gaiaId = '',
        bool $hasChannel = false,
        bool $isLoggedIn = true,
        array $accounts = []
    ) {
        $this->name = $name;
        $this->email = $email;
        $this->avatar = $avatar;
        $this->channelId = $channelId;
        $this->handle = $handle;
        $this->byline = $byline;
        $this->gaiaId = $gaiaId;
        $this->hasChannel = $hasChannel;
        $this->isLoggedIn = $isLoggedIn;
        $this->accounts = $accounts;
    }

    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'email' => $this->email,
            'avatar' => $this->avatar,
            'channelId' => $this->channelId,
            'handle' => $this->handle,
            'byline' => $this->byline,
            'gaiaId' => $this->gaiaId,
            'hasChannel' => $this->hasChannel,
            'is_logged_in' => $this->isLoggedIn,
            'logged_in' => $this->isLoggedIn,
            'auth' => 'cookie',
            'accounts' => $this->accounts,
        ];
    }
}