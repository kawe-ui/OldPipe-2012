<?php
function flags_defs(): array
{
    return [
        [
            'id'       => 'hide_player_toggle',
            'category' => 'Interface',
            'title'    => 'Hide the "Toggle player to 2012/2014" button',
            'desc'     => 'Hides the link that switches between the 2012 and 2014 players on the watch page.',
            'default'  => true,
            'new'      => true,
        ],
        [
            'id'       => 'show_annotations',
            'category' => 'Interface',
            'title'    => 'Show annotations',
            'desc'     => 'Show video annotations in the player. When off, the annotations button disappears from the player completely.',
            'default'  => true,
        ],
        [
            'id'       => 'hide_annotations_button',
            'category' => 'Interface',
            'title'    => 'Hide the "Annotations" button',
            'desc'     => 'Completely hides the annotation buttons on the watch page: the Hide/Show annotations button and the Annotations link in the menu under the video. Turn it off and they come back.',
            'default'  => false,
            'new'      => true,
        ],
        [
            'id'       => 'wide_player',
            'category' => 'Interface',
            'title'    => 'Wide player by default',
            'desc'     => 'Open the watch page with the bigger player.',
            'default'  => false,
        ],
        [
            'id'           => 'dark_mode',
            'category'     => 'Interface',
            'title'        => 'Dark theme',
            'desc'         => 'A dark colour scheme for OldPipe.',
            'default'      => false,
            'experimental' => true,
            'soon'         => true,
        ],
        [
            'id'       => 'autoplay',
            'category' => 'Playback',
            'title'    => 'Autoplay',
            'desc'     => 'Start playing as soon as the watch page loads.',
            'default'  => false,
        ],
        [
            'id'       => 'default_quality',
            'category' => 'Playback',
            'title'    => 'Default quality',
            'desc'     => 'Preferred quality when a video starts. If a video does not have it, the player picks the closest one.',
            'default'  => 'auto',
            'options'  => [
                ['value' => 'auto', 'label' => 'Auto'],
                ['value' => '720',  'label' => '720p'],
                ['value' => '480',  'label' => '480p'],
                ['value' => '360',  'label' => '360p'],
                ['value' => '240',  'label' => '240p'],
            ],
        ],
        [
            'id'       => 'show_dislikes',
            'category' => 'Content',
            'title'    => 'Show dislike counts',
            'desc'     => 'Show the dislike count and the like/dislike bar on the watch page.',
            'default'  => true,
        ],
        [
            'id'       => 'yoodles_logo',
            'category' => 'Interface',
            'title'    => 'Yoodles logo (site logo)',
            'desc'     => 'Replace the main YouTube logo on the site with a 2012-era Yoodle. Images live in /yts/img/yoodles/.',
            'default'  => 'default',
            'options'  => [
                ['value' => 'default',         'label' => 'Default (2011–2013 logo)'],
                ['value' => 'YouTube_Nij3F',    'label' => 'Japan launch (I guess?)'],
                ['value' => 'Hungary_launch_yoodle-vfl-LtVkD',  'label' => 'Hungary launch'],
                ['value' => 'Ukraine_launch_110x30-vflUbIt4m',  'label' => 'Ukraine launch'],
                ['value' => 'Olympics_yoodle-vfl2tEjKP',        'label' => 'Olympics 2012'],
            ],
        ],
    ];
}

function flags_saved(): array
{
    static $saved = null;
    if ($saved === null) {
        $saved = [];
        if (!empty($_COOKIE['oldpipe_flags'])) {
            $data = json_decode((string)$_COOKIE['oldpipe_flags'], true);
            if (is_array($data)) {
                $saved = $data;
            }
        }
    }
    return $saved;
}

function flag(string $id)
{
    foreach (flags_defs() as $f) {
        if ($f['id'] !== $id) {
            continue;
        }
        $saved = flags_saved();
        if (!array_key_exists($id, $saved)) {
            return $f['default'];
        }
        $value = $saved[$id];

        if (isset($f['options'])) {
            foreach ($f['options'] as $o) {
                if ((string)$o['value'] === (string)$value) {
                    return (string)$value;
                }
            }
            return $f['default'];
        }
        return is_bool($value) ? $value : $f['default'];
    }
    return null;
}

function flag_player_vq(): string
{
    $map = [
        '720' => 'hd720',
        '480' => 'large',
        '360' => 'medium',
        '240' => 'small',
    ];
    return $map[flag('default_quality')] ?? 'auto';
}

function flag_yoodles_logo_path(): string
{
    $id = (string)flag('yoodles_logo');
    $map = [
        'YouTube_Nij3F'                     => '/yts/img/yoodles/YouTube_Nij3F.webp',
        'Hungary_launch_yoodle-vfl-LtVkD'   => '/yts/img/yoodles/Hungary_launch_yoodle-vfl-LtVkD.webp',
        'Ukraine_launch_110x30-vflUbIt4m'   => '/yts/img/yoodles/Ukraine_launch_110x30-vflUbIt4m.webp',
        'Olympics_yoodle-vfl2tEjKP'         => '/yts/img/yoodles/Olympics_yoodle-vfl2tEjKP.webp',
    ];
    return $map[$id] ?? '/yts/img/pixel-vfl3z5WfW.gif';
}