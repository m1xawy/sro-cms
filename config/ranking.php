<?php

return [
    'menu' => [
        'ranking_player' => [
            'enabled' => true,
            'sort' => 1,
            'name' => 'Player Ranking',
            'image' => 'fa fa-users',
            'route' => 'ranking.player',
        ],
        'ranking_guild' => [
            'enabled' => true,
            'sort' => 2,
            'name' => 'Guild Ranking',
            'image' => 'fa fa-users',
            'route' => 'ranking.guild',
        ],
        'ranking_job' => [
            'enabled' => true,
            'sort' => 3,
            'name' => 'Job Ranking',
            'image' => 'fa fa-users',
            'route' => 'ranking.job',
        ],
        'ranking_honor' => [
            'enabled' => true,
            'sort' => 4,
            'name' => 'Honor Ranking',
            'image' => 'fa fa-users',
            'route' => 'ranking.honor',
        ],
        'ranking_unique' => [
            'enabled' => true,
            'sort' => 5,
            'name' => 'Unique Ranking',
            'image' => 'fa fa-users',
            'route' => 'ranking.unique',
        ],
        'ranking_unique_monthly' => [
            'enabled' => false,
            'sort' => 6,
            'name' => 'Unique Ranking (Monthly)',
            'image' => 'fa fa-users',
            'route' => 'ranking.unique-monthly',
        ],
        'ranking_fortress_player' => [
            'enabled' => false,
            'sort' => 7,
            'name' => 'Fortress War (Player)',
            'image' => 'fa fa-users',
            'route' => 'ranking.fortress-player',
        ],
        'ranking_fortress_guild' => [
            'enabled' => false,
            'sort' => 8,
            'name' => 'Fortress War (Guild)',
            'image' => 'fa fa-users',
            'route' => 'ranking.fortress-guild',
        ],
        'ranking_pvp_kd' => [
            'enabled' => false,
            'sort' => 9,
            'name' => 'Pvp K/D Ranking',
            'image' => 'fa fa-users',
            'route' => 'ranking.pvp-kd',
        ],
        'ranking_job_kd' => [
            'enabled' => false,
            'sort' => 10,
            'name' => 'Job K/D Ranking',
            'image' => 'fa fa-users',
            'route' => 'ranking.job-kd',
        ],
    ],
    'job_menu' => [
        'ranking_job_all' => [
            'enabled' => true,
            'sort' => 1,
            'name' => 'All',
            'image' => 'fa fa-users',
            'route' => 'ranking.job-all',
        ],
        'ranking_job_hunters' => [
            'enabled' => true,
            'sort' => 2,
            'name' => 'Hunters',
            'image' => 'fa fa-users',
            'route' => 'ranking.job-hunter',
        ],
        'ranking_job_thieves' => [
            'enabled' => true,
            'sort' => 3,
            'name' => 'Thieves',
            'image' => 'fa fa-users',
            'route' => 'ranking.job-thieve',
        ],
        'ranking_job_traders' => [
            'enabled' => true,
            'sort' => 4,
            'name' => 'Traders',
            'image' => 'fa fa-users',
            'route' => 'ranking.job-trader',
        ],
    ],
    'custom' => [
        'level' => [
            'enabled' => false,
            'sort' => 11,
            'name' => 'Level Ranking',
            'image' => 'fa fa-users',
            'route' => [
                'name' => 'ranking.custom',
                'params' => ['type' => 'level']
            ],
            'query' => 'SELECT TOP(25) Charname16 AS CharName, CharID, RefObjID, CurLevel AS Level, ExpOffset AS Exp
                         FROM SILKROAD_R_SHARD.._Char
                         WHERE CharID > 0
                         ORDER BY CurLevel DESC, ExpOffset DESC',
        ],
        'gold' => [
            'enabled' => false,
            'sort' => 12,
            'name' => 'Gold Ranking',
            'image' => 'fa fa-users',
            'route' => [
                'name' => 'ranking.custom',
                'params' => ['type' => 'gold']
            ],
            'query' => 'SELECT TOP(25) Charname16 AS CharName, CharID, RefObjID, CurLevel AS Level, RemainGold AS Gold
                         FROM SILKROAD_R_SHARD.._Char
                         WHERE CharID > 0
                         ORDER BY CurLevel DESC, RemainGold DESC',
        ],
    ],
    'hidden' => [
        'characters' => [
            '[GM]Eva',
            '[GM]m1xawy',
        ],
        'guilds' => [
            'RigidStaff',
        ],
    ],
    'extra' => [
        'character_status' => false,
        'character_build' => false,
        'character_buff' => false,
        'character_job' => false,
        'character_pvp_kd' => false,
        'character_job_kd' => false,
        'character_item_points' => true,
        'character_honor_points' => false,
        'character_unique_points' => false,
        'character_unique_history' => false,
        'character_global_history' => false,
        'character_pvp_kill' => false,
        'character_job_kill' => false,
        'guild_item_points' => false,
    ],
    'uniques' => [
        'MOB_CH_TIGERWOMAN' => [
            'id' => 1954,
            'name' => 'Tiger Girl',
            'image' => 'images/tw_icon_unique.png',
            'points' => 1
        ],
        'MOB_OA_URUCHI' => [
            'id' => 1982,
            'name' => 'Uruchi',
            'image' => 'images/tw_icon_unique.png',
            'points' => 2
        ],
        'MOB_KK_ISYUTARU' => [
            'id' => 2002,
            'name' => 'Isyutaru',
            'image' => 'images/tw_icon_unique.png',
            'points' => 3
        ],
        'MOB_TK_BONELORD' => [
            'id' => 3810,
            'name' => 'Lord Yarkan',
            'image' => 'images/tw_icon_unique.png',
            'points' => 4
        ],
        'MOB_RM_TAHOMET' => [
            'id' => 3875,
            'name' => 'Demon Shaitan',
            'image' => 'images/tw_icon_unique.png',
            'points' => 5
        ],
        'MOB_AM_IVY' => [
            'id' => 14778,
            'name' => 'Captain Ivy',
            'image' => 'images/tw_icon_unique.png',
            'points' => 2
        ],
        'MOB_EU_KERBEROS' => [
            'id' => 5871,
            'name' => 'Cerberus',
            'image' => 'images/tw_icon_unique.png',
            'points' => 1
        ],
        'MOB_RM_ROC' => [
            'id' => 3877,
            'name' => 'Roc',
            'image' => 'images/tw_icon_unique.png',
            'points' => 15
        ],
        'MOB_TQ_WHITESNAKE' => [
            'id' => 14839,
            'name' => 'Medusa',
            'image' => 'images/tw_icon_unique.png',
            'points' => 10
        ],
    ],
    'hwan_level' => [
        0 => [
            1 => 'Captain',
            2 => 'General',
            3 => 'Senior General',
            4 => 'Chief General',
            5 => 'Vice Lord',
            6 => 'General Lord',
        ],
        1 => [
            1 => 'Knight',
            2 => 'Baronet',
            3 => 'Baron',
            4 => 'Count',
            5 => 'Marquis',
            6 => 'Duke',
        ],
    ],
    'skill_mastery' => [
        257 => [
            "name" => "Blade",
            "image" => "images/skillmastery/china/mastery_sword.png"
        ],
        258 => [
            "name" => "Glavie",
            "image" => "images/skillmastery/china/mastery_spear.png"
        ],
        259 => [
            "name" => "Bow",
            "image" => "images/skillmastery/china/mastery_bow.png"
        ],
        273 => [
            "name" => "Cold",
            "image" => "images/skillmastery/china/mastery_cold.png"
        ],
        274 => [
            "name" => "Lightning",
            "image" => "images/skillmastery/china/mastery_lightning.png"
        ],
        275 => [
            "name" => "Fire",
            "image" => "images/skillmastery/china/mastery_fire.png"
        ],
        276 => [
            "name" => "Force",
            "image" => "images/skillmastery/china/mastery_gigong.png"
        ],
        277 => [
            "name" => "Recovery",
            "image" => "images/skillmastery/china/mastery_water.png"
        ],
        513 => [
            "name" => "Warrior",
            "image" => "images/skillmastery/europe/eu_warrior.png"
        ],
        514 => [
            "name" => "Wizard",
            "image" => "images/skillmastery/europe/eu_wizard.png"
        ],
        515 => [
            "name" => "Rogue",
            "image" => "images/skillmastery/europe/eu_rog.png"
        ],
        516 => [
            "name" => "Warlock",
            "image" => "images/skillmastery/europe/eu_warlock.png"
        ],
        517 => [
            "name" => "Bard",
            "image" => "images/skillmastery/europe/eu_bard.png"
        ],
        518 => [
            "name" => "Cleric",
            "image" => "images/skillmastery/europe/eu_cleric.png"
        ],
    ],
    'top_image' => [
        1 => 'images/rank1.png',
        2 => 'images/rank2.png',
        3 => 'images/rank3.png',
    ],
    'honor_level' => [
        1 => 'images/com_honor_level_1.png',
        2 => 'images/com_honor_level_2.png',
        3 => 'images/com_honor_level_3.png',
        4 => 'images/com_honor_level_4.png',
        5 => 'images/com_honor_level_5.png',
    ],
    'job_type' => [
        0 => [
            'name' => 'None',
            'small_image' => '',
            'image' => '',
        ],
        1 => [
            'name' => 'Hunter',
            'small_image' => 'images/com_job_hunter.png',
            'image' => 'images/job_hunter_icon.png',
        ],
        2 => [
            'name' => 'Thief',
            'small_image' => 'images/com_job_thief.png',
            'image' => 'images/job_teaf_icon.png',
        ],
        3 => [
            'name' => 'Trader',
            'small_image' => 'images/com_job_merchant.png',
            'image' => 'images/job_trader_icon.png',
        ],
    ],
    'job_type_vsro' => [
        0 => [
            'name' => 'None',
            'small_image' => '',
            'image' => '',
        ],
        1 => [
            'name' => 'Trader',
            'small_image' => 'images/com_job_merchant.png',
            'image' => 'images/job_trader_icon.png',
        ],
        2 => [
            'name' => 'Thief',
            'small_image' => 'images/com_job_thief.png',
            'image' => 'images/job_teaf_icon.png',
        ],
        3 => [
            'name' => 'Hunter',
            'small_image' => 'images/com_job_hunter.png',
            'image' => 'images/job_hunter_icon.png',
        ],
    ],
    'vip_level' => [
        "level_access" => 4,
        "level" => [
            0 => [
                'name' => "Normal",
                'image' => "",
            ],
            1 => [
                'name' => "Iron",
                'image' => "images/viplevel_1.jpg",
            ],
            2 => [
                'name' => "Bronze",
                'image' => "images/viplevel_2.jpg",
            ],
            3 => [
                'name' => "Silver",
                'image' => "images/viplevel_3.jpg",
            ],
            4 => [
                'name' => "Gold",
                'image' => "images/viplevel_4.jpg",
            ],
            5 => [
                'name' => "Platinum",
                'image' => "images/viplevel_5.jpg",
            ],
            6 => [
                'name' => "VIP",
                'image' => "images/viplevel_6.jpg",
            ],
        ],
        "type" => [
            0 => "General",
            1 => "VIP",
            2 => "New",
            3 => "Returne",
            4 => "Free"
        ]
    ],
    'guild_permission' => [
        -1 => 'All',
        0 => 'None',
        1 => 'Join',
        2 => 'Withdraw',
        4 => 'Union',
        8 => 'Storage',
        16 => 'Notice',
    ],
    'guild_authority' => [
        1 => 'Leader',
        2 => 'Deputy Commander',
        4 => 'Fortress War Administrator',
        8 => 'Production Administrator',
        16 => 'Training Administrator',
        32 => 'Military Engineer',
    ],
    'character_race' => [
        0 => [
            'name' => 'Chinese',
            'image' => 'images/com_kindred_china.png',
        ],
        1 => [
            'name' => 'Europe',
            'image' => 'images/com_kindred_europe.png',
        ],
    ],
    'character_image' => [
        1907 => "interface/character/char_ch_man1.ddj",
        1908 => "interface/character/char_ch_man2.ddj",
        1909 => "interface/character/char_ch_man3.ddj",
        1910 => "interface/character/char_ch_man4.ddj",
        1911 => "interface/character/char_ch_man5.ddj",
        1912 => "interface/character/char_ch_man6.ddj",
        1913 => "interface/character/char_ch_man7.ddj",
        1914 => "interface/character/char_ch_man8.ddj",
        1915 => "interface/character/char_ch_man9.ddj",
        1916 => "interface/character/char_ch_man10.ddj",
        1917 => "interface/character/char_ch_man11.ddj",
        1918 => "interface/character/char_ch_man12.ddj",
        1919 => "interface/character/char_ch_man13.ddj",
        1920 => "interface/character/char_ch_woman1.ddj",
        1921 => "interface/character/char_ch_woman2.ddj",
        1922 => "interface/character/char_ch_woman3.ddj",
        1923 => "interface/character/char_ch_woman4.ddj",
        1924 => "interface/character/char_ch_woman5.ddj",
        1925 => "interface/character/char_ch_woman6.ddj",
        1926 => "interface/character/char_ch_woman7.ddj",
        1927 => "interface/character/char_ch_woman8.ddj",
        1928 => "interface/character/char_ch_woman9.ddj",
        1929 => "interface/character/char_ch_woman10.ddj",
        1930 => "interface/character/char_ch_woman11.ddj",
        1931 => "interface/character/char_ch_woman12.ddj",
        1932 => "interface/character/char_ch_woman13.ddj",
        14717 => "interface/character/char_eu_man1.ddj",
        14718 => "interface/character/char_eu_man2.ddj",
        14719 => "interface/character/char_eu_man3.ddj",
        14720 => "interface/character/char_eu_man4.ddj",
        14721 => "interface/character/char_eu_man5.ddj",
        14722 => "interface/character/char_eu_man6.ddj",
        14723 => "interface/character/char_eu_man7.ddj",
        14724 => "interface/character/char_eu_man8.ddj",
        14725 => "interface/character/char_eu_man9.ddj",
        14726 => "interface/character/char_eu_man10.ddj",
        14727 => "interface/character/char_eu_man11.ddj",
        14728 => "interface/character/char_eu_man12.ddj",
        14729 => "interface/character/char_eu_man13.ddj",
        14730 => "interface/character/char_eu_woman1.ddj",
        14731 => "interface/character/char_eu_woman2.ddj",
        14732 => "interface/character/char_eu_woman3.ddj",
        14733 => "interface/character/char_eu_woman4.ddj",
        14734 => "interface/character/char_eu_woman5.ddj",
        14735 => "interface/character/char_eu_woman6.ddj",
        14736 => "interface/character/char_eu_woman7.ddj",
        14737 => "interface/character/char_eu_woman8.ddj",
        14738 => "interface/character/char_eu_woman9.ddj",
        14739 => "interface/character/char_eu_woman10.ddj",
        14740 => "interface/character/char_eu_woman11.ddj",
        14741 => "interface/character/char_eu_woman12.ddj",
        14742 => "interface/character/char_eu_woman13.ddj",
    ],
    'character_image_vsro' => [
        1907 => "interface/character/char_ch_man1.ddj",
        1908 => "interface/character/char_ch_man2.ddj",
        1909 => "interface/character/char_ch_man3.ddj",
        1910 => "interface/character/char_ch_man4.ddj",
        1911 => "interface/character/char_ch_man5.ddj",
        1912 => "interface/character/char_ch_man6.ddj",
        1913 => "interface/character/char_ch_man7.ddj",
        1914 => "interface/character/char_ch_man8.ddj",
        1915 => "interface/character/char_ch_man9.ddj",
        1916 => "interface/character/char_ch_man10.ddj",
        1917 => "interface/character/char_ch_man11.ddj",
        1918 => "interface/character/char_ch_man12.ddj",
        1919 => "interface/character/char_ch_man13.ddj",
        1920 => "interface/character/char_ch_woman1.ddj",
        1921 => "interface/character/char_ch_woman2.ddj",
        1922 => "interface/character/char_ch_woman3.ddj",
        1923 => "interface/character/char_ch_woman4.ddj",
        1924 => "interface/character/char_ch_woman5.ddj",
        1925 => "interface/character/char_ch_woman6.ddj",
        1926 => "interface/character/char_ch_woman7.ddj",
        1927 => "interface/character/char_ch_woman8.ddj",
        1928 => "interface/character/char_ch_woman9.ddj",
        1929 => "interface/character/char_ch_woman10.ddj",
        1930 => "interface/character/char_ch_woman11.ddj",
        1931 => "interface/character/char_ch_woman12.ddj",
        1932 => "interface/character/char_ch_woman13.ddj",
        14875 => "interface/character/char_eu_man1.ddj",
        14876 => "interface/character/char_eu_man2.ddj",
        14877 => "interface/character/char_eu_man3.ddj",
        14878 => "interface/character/char_eu_man4.ddj",
        14879 => "interface/character/char_eu_man5.ddj",
        14880 => "interface/character/char_eu_man6.ddj",
        14881 => "interface/character/char_eu_man7.ddj",
        14882 => "interface/character/char_eu_man8.ddj",
        14883 => "interface/character/char_eu_man9.ddj",
        14884 => "interface/character/char_eu_man10.ddj",
        14885 => "interface/character/char_eu_man11.ddj",
        14886 => "interface/character/char_eu_man12.ddj",
        14887 => "interface/character/char_eu_man13.ddj",
        14888 => "interface/character/char_eu_woman1.ddj",
        14889 => "interface/character/char_eu_woman2.ddj",
        14890 => "interface/character/char_eu_woman3.ddj",
        14891 => "interface/character/char_eu_woman4.ddj",
        14892 => "interface/character/char_eu_woman5.ddj",
        14893 => "interface/character/char_eu_woman6.ddj",
        14894 => "interface/character/char_eu_woman7.ddj",
        14895 => "interface/character/char_eu_woman8.ddj",
        14896 => "interface/character/char_eu_woman9.ddj",
        14897 => "interface/character/char_eu_woman10.ddj",
        14898 => "interface/character/char_eu_woman11.ddj",
        14899 => "interface/character/char_eu_woman12.ddj",
        14900 => "interface/character/char_eu_woman13.ddj",
    ],
];
