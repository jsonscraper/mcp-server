<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';

use JsonScraper\Mcp\{ApiRequestFailure, Factory};

$calls = [];
$protocol = Factory::protocol(static function (string $product, string $path, array $args) use (&$calls): array {
    $calls[] = [$product, $path, $args];
    if ($path === '/v1/media/insight') {
        throw new ApiRequestFailure(410, 1, false);
    }
    return ['status' => 'ok', 'ig' => ['next_page_id' => 'next-page']];
});
$call = static fn(string $name, array $arguments): array => $protocol->dispatch([
    'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
    'params' => compact('name', 'arguments'),
], '{"instagram":"fixture"}');
$check = static function (bool $condition, string $label): void {
    if (!$condition) {
        throw new RuntimeException($label);
    }
};

$hashtag = $call('instagram_gql_hashtag_medias', ['name' => 'nature', 'page_id' => 'next-page']);
$check(!$hashtag['result']['isError'] && end($calls) === ['instagram', '/gql/hashtag/medias', ['name' => 'nature', 'page_id' => 'next-page']], 'Hashtag route and cursor');
$location = $call('instagram_v2_location_search', ['query' => 'Louvre']);
$check(!$location['result']['isError'] && end($calls)[1] === '/v2/location/search', 'Place search route');
$legacy = $call('instagram_v2_hashtag_medias_top', ['name' => 'nature', 'page_id' => 'next-page']);
$check($legacy['result']['structuredContent']['mcp_compatibility']['pagination_supported'] === true, 'v2 hashtag cursors');
$reels = $call('instagram_v2_fbsearch_reels', ['query' => 'nature']);
$check($reels['result']['structuredContent']['mcp_compatibility']['replacement_tool'] === 'instagram_gql_topsearch', 'Reels replacement');
$before = count($calls);
$retired = $call('instagram_v2_fbsearch_reels', ['query' => 'nature', 'reels_max_id' => 'old-cursor']);
$check($retired['error']['code'] === -32602 && count($calls) === $before, 'Legacy cursor rejected before transport');
$gone = $call('instagram_v1_media_insight', ['media_id' => '123']);
$check(str_contains($gone['result']['content'][0]['text'], '410 Gone'), 'Retired route message');
echo "Instagram search: six contract checks passed.\n";
