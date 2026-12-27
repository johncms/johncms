<?php

// Default configuration
return [
    'johncms' => [
        // Deprecated, see the mod_* keys below: the lists of the community are community.view.
        'active'                  => 1,
        'antiflood'               => [
            'mode'    => 2,
            'day'     => 10,
            'night'   => 30,
            'dayfrom' => 10,
            'dayto'   => 22,
        ],
        'clean_time'              => 0,
        // @login in posts and comments. Zero switches a limit off: max_per_text is how many
        // people one text may mention (more is a form error), per_hour how many notifications
        // one author may cause in an hour, min_account_age_hours how old an account has to be
        // before its mentions tell anybody.
        'mentions'                => [
            'max_per_text'          => 5,
            'per_hour'              => 30,
            'min_account_age_hours' => 24,
        ],
        // Corrections to the sitemap, set in /admin/settings/sitemap. Addresses are paths of the
        // site or full URLs; `*` in an excluded one stands for any characters.
        'sitemap'                 => [
            'excluded'   => [],
            'additional' => [],
        ],
        // What happens to a picture uploaded into the text editor. `max_width` / `max_height`
        // are the bounds it is scaled down to fit in, zero leaving a side unconstrained;
        // `convert` is 'original', 'jpeg' or 'webp'.
        'editor_images'           => [
            'max_size'   => 5120,
            'max_width'  => 1600,
            'max_height' => 1600,
            'quality'    => 82,
            'convert'    => 'original',
        ],
        'copyright'               => 'JohnCMS',
        // The name under the icon on a home screen, where a long one is cut. Empty: the name above.
        'site_short_name'         => '',
        // The picture of a link preview (Open Graph) for a page without one of its own, uploaded in
        // /admin/settings or written here by hand: a path on the site or a URL, 1200×630 is what
        // the services show widest. Empty: the logo of the site, then its icon, then the one of
        // the theme, as a small square preview.
        'og_image'                => '',
        'homepage_welcome'        => '',
        'email'                   => 'no-reply@example.com',
        'flsz'                    => 1000,
        'gzip'                    => 1,
        'homeurl'                 => 'http://localhost',
        'privacy_policy_url'      => '',
        'terms_of_use_url'        => '',
        'personal_data_policy_url' => '',
        'cookie_policy_url'       => '',
        'cookie_banner_enabled'   => 0,
        'cookie_banner_version'   => 1,
        // Offer the visitor to refuse everything but the necessary cookies.
        'cookie_banner_necessary' => 0,
        'cookie_banner_text'      => [],
        'karma'                   => [
            'karma_points' => 5,
            'karma_time'   => 86400,
            'forum'        => 10,
            'time'         => 0,
            'on'           => 1,
            'adm'          => 0,
        ],
        'lng'                     => 'ru',
        'lng_list'                => [
            'en' => [
                'name'    => 'English',
                'version' => 1.0,
            ],
        ],
        // Whether a new account waits for an administrator to confirm it. Null means the site has
        // not decided since the setting was split off mod_reg, and the old number still answers.
        'registration_moderation' => null,
        // Whether a module has comments at all. A feature of the module, not a right of anybody,
        // so these stay settings; each is edited in the settings of its module in the panel.
        'mod_lib_comm'            => true,
        'mod_down_comm'           => true,
        'mod_album_comm'          => true,
        // Deprecated: who may open a module and write in it is a permission of the guest and the
        // user roles. Kept only so that auth:migrate-legacy-access can read what a site had; they
        // are read nowhere else and disappear with the numeric access levels.
        'mod_reg'                 => 2,
        'mod_forum'               => 2,
        'mod_guest'               => 2,
        'mod_lib'                 => 2,
        'mod_down'                => 2,
        'meta_key'                => 'johncms',
        'meta_desc'               => 'Powered by JohnCMS http://johncms.com',
        'skindef'                 => 'default',
        'timeshift'               => 3,
        'meta_title'              => 'JohnCMS',
        'user_email_required'     => 1,
        'user_email_confirmation' => 1,
        // Whether guests may open a short card of a member; the whole profile stays for members.
        'public_profiles'         => 0,
    ],
];
