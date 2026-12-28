<?php

return [
    'xtremetop100' => [
        'enabled' => false, // Postback url: https://localhost/postback/xtremetop100
        'name' => 'XtremeTop100',
        'route' => 'xtremetop100',
        'image' => 'https://www.xtremetop100.com/votenew.jpg',
        'url' => 'https://www.xtremetop100.com/in.php?site=SERVER_ID&postback={JID}',
        'ip' => '137.74.41.178, 2001:41d0:305:2100::413b',
        'reward' => 5,
        'type' => 0,
        'timeout' => 12,
    ],
    'gtop100' => [
        'enabled' => false, // Postback url: https://localhost/postback/gtop100
        'name' => 'GTop100',
        'route' => 'gtop100',
        'image' => 'https://gtop100.com/images/votebutton.jpg',
        'url' => 'https://gtop100.com/Silkroad-Online/SERVER_ID?vote=1&pingUsername={JID}',
        'pingbackkey' => '',
        'reward' => 5,
        'type' => 0,
        'timeout' => 12,
    ],
    'topg' => [
        'enabled' => false, // Postback url: https://localhost/postback/topg
        'name' => 'TopG',
        'route' => 'topg',
        'image' => 'https://topg.org/topg.gif',
        'url' => 'https://topg.org/silkroad-private-servers/server-SERVER_ID-{JID}',
        'ip' => '145.239.130.28',
        'reward' => 5,
        'type' => 0,
        'timeout' => 12,
    ],
    'top100arena' => [
        'enabled' => false, // Postback url: https://localhost/postback/top100arena
        'name' => 'Top100 Arena',
        'route' => 'top100arena',
        'image' => 'https://www.top100arena.com/hit/101410/medium',
        'url' => 'https://www.top100arena.com/listing/SERVER_ID/vote?incentive={JID}',
        'secret' => '',
        'ip' => '168.144.14.137',
        'reward' => 5,
        'type' => 0,
        'timeout' => 24,
    ],
    'arenatop100' => [
        'enabled' => false, // Postback url: https://localhost/postback/arenatop100?key=YOUR_SECRET
        'name' => 'Arena Top100',
        'route' => 'arenatop100',
        'image' => 'https://arenatop100.com/vote-banner.webp',
        'url' => 'https://arenatop100.com/details/SERVER_ID?userId={JID}',
        'secret' => '',
        'reward' => 5,
        'type' => 0,
        'timeout' => 12,
    ],
    'silkroadservers' => [
        'enabled' => false, // Postback url: https://localhost/postback/silkroadservers?key=YOUR_SECRET
        'name' => 'Silkroad Servers',
        'route' => 'silkroadservers',
        'image' => 'https://silkroad-servers.com/images/button.png',
        'url' => 'https://silkroad-servers.com/index.php?a=in&u=SERVER_ID&id={JID}',
        'ip' => '111.90.156.62',
        'secret' => '',
        'reward' => 5,
        'type' => 0,
        'timeout' => 24,
    ],
    'privateserver' => [
        'enabled' => false, // Callback URL: https://localhost/postback/privateserver
        'name' => 'Private Servers',
        'route' => 'privateserver',
        'image' => 'https://private-server.ws/images/vote_button.jpg',
        'url' => 'https://private-server.ws/index.php?a=in&u=SERVER_ID&id={JID}',
        'secret' => '',
        'reward' => 5,
        'type' => 0,
        'timeout' => 12,
    ],
    'vote4rewards' => [
        'enabled' => false, // Postback url: https://localhost/postback/vote4rewards
        'name' => 'Vote4Rewards',
        'route' => 'vote4rewards',
        'image' => 'https://vote4rewards.de/vote4rewards_small_banner.png',
        'webhook_secret' => '',
        'url' => 'https://vote4rewards.de/vote/SERVER_UUID?rewarder={JID}',
        'ip' => '91.98.130.153',
        'reward' => 2,
        'type' => 0,
        'timeout' => 6,
    ],
    'elitetop100x' => [
        'enabled' => false, // Postback url: https://localhost/postback/elitetop100x
        'name' => 'EliteTop100x',
        'route' => 'elitetop100x',
        'image' => 'https://www.elitetop100x.com/public/icons/buttonvote.jpg',
        'url' => 'https://www.elitetop100x.com/vote/SERVER_ID?postback={JID}',
        'secret' => '',
        'reward' => 5,
        'type' => 0,
        'timeout' => 12,
    ],
    'silkroadtopservers' => [
        'enabled' => false, // Postback url: https://localhost/postback/silkroadtopservers?postback={USER_ID}
        'name' => 'SilkroadTopServers',
        'route' => 'silkroadtopservers',
        'image' => 'https://silkroadtopservers.com/uploads/logo.png',
        'url' => 'https://www.silkroadtopservers.com/server.php?id=SERVER_ID&jid={JID}',
        'reward' => 5,
        'type' => 0,
        'timeout' => 12,
    ],
];
