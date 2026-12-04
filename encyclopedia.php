<?php
declare(strict_types=1);

const TAXA_API = 'https://api.inaturalist.org/v1/taxa';
const GROUP_IDS = ['Animals' => 1, 'Plants' => 47126, 'Fungi' => 47170];
const PAGE_SIZE = 12;
const GALLERY_SIZE = 8;

function requestJson(string $url, array $params, int $cacheSeconds, array $headers = []): ?array
{
    $url .= '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    $directory = sys_get_temp_dir() . '/life-encyclopedia-' . substr(hash('sha256', __DIR__), 0, 12);
    if (!is_dir($directory)) {
        @mkdir($directory, 0700);
    }
    $cache = $directory . '/' . hash('sha256', $url . implode("\n", $headers)) . '.json';
    if (is_file($cache) && filemtime($cache) >= time() - $cacheSeconds) {
        $stored = json_decode((string) @file_get_contents($cache), true);
        if (is_array($stored)) {
            return $stored;
        }
    }

    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 7,
        CURLOPT_USERAGENT => 'LifeEncyclopedia/1.0 (species field guide)',
        CURLOPT_HTTPHEADER => ['Accept: application/json', ...$headers],
    ]);
    if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
        curl_setopt($handle, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
    }
    $response = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    if ($status === 404 && str_starts_with($url, TAXA_API . '/')) {
        return ['results' => []];
    }
    if (!is_string($response) || $status !== 200) {
        return null;
    }
    $data = json_decode($response, true);
    if (is_array($data)) {
        @file_put_contents($cache, $response, LOCK_EX);
        return $data;
    }
    return null;
}

function escape(string|int|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function plainText(?string $value): string
{
    return trim(html_entity_decode(strip_tags($value ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function httpsUrl(?string $value, array $hosts): ?string
{
    $parts = parse_url($value ?? '');
    return ($parts['scheme'] ?? null) === 'https' && in_array($parts['host'] ?? '', $hosts, true)
        ? $value
        : null;
}

function browseUrl(string $query, string $group, int $page = 1): string
{
    $params = array_filter([
        'q' => $query,
        'group' => $group === 'All' ? '' : $group,
        'page' => $page === 1 ? '' : $page,
    ], static fn ($value) => $value !== '');
    return $params ? '/?' . http_build_query($params) : '/';
}

function speciesUrl(array $entry): string
{
    $name = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $entry['name']) ?: $entry['scientific'];
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    return '/species/' . ($slug ?: 'species') . '-' . $entry['id'];
}

function taxonPhoto(?array $photo): ?array
{
    $hosts = ['inaturalist-open-data.s3.amazonaws.com'];
    $url = httpsUrl($photo['medium_url'] ?? null, $hosts);
    if (!$url || empty($photo['id']) || empty($photo['attribution'])
        || !in_array($photo['license_code'] ?? '', ['cc0', 'cc-by', 'cc-by-sa'], true)) {
        return null;
    }
    return [
        'url' => preg_replace('~/medium(?=\.[a-z]+$)~i', '/large', $url),
        'thumb' => $url,
        'credit' => $photo['attribution'],
        'source' => 'https://www.inaturalist.org/photos/' . (int) $photo['id'],
    ];
}

function speciesEntry(array $taxon): array
{
    $group = 'Species';
    foreach (GROUP_IDS as $name => $ancestorId) {
        if (in_array($ancestorId, $taxon['ancestor_ids'] ?? [], true)) {
            $group = $name;
            break;
        }
    }
    $scientific = $taxon['name'];
    $count = $taxon['observations_count'] ?? null;
    $observations = is_int($count)
        ? number_format($count) . ($count === 1 ? ' observation' : ' observations') . ' on iNaturalist'
        : '';

    return [
        'id' => $taxon['id'], 'name' => ($taxon['preferred_common_name'] ?? '') ?: $scientific,
        'scientific' => $scientific, 'group' => $group,
        'summary' => $observations,
        'photo' => taxonPhoto($taxon['default_photo'] ?? null),
    ];
}

function searchCriteria(array $input): array
{
    $query = is_string($input['q'] ?? null) ? trim($input['q']) : '';
    preg_match('/^.{0,100}/us', $query, $trimmed);
    $group = is_string($input['group'] ?? null) && isset(GROUP_IDS[$input['group']]) ? $input['group'] : 'All';
    return [$trimmed[0] ?? '', $group];
}

function searchSpecies(string $query, string $group, int $page, int $limit = PAGE_SIZE, bool $autocomplete = false): ?array
{
    $params = [
        'rank' => 'species', 'is_active' => 'true', 'locale' => 'en', 'per_page' => $limit,
        'page' => $page, 'taxon_id' => GROUP_IDS[$group] ?? implode(',', GROUP_IDS),
    ];
    $params += $query === '' ? ['order_by' => 'observations_count', 'order' => 'desc'] : ['q' => $query];
    $url = $autocomplete && $query !== '' ? TAXA_API . '/autocomplete' : TAXA_API;
    $data = requestJson($url, $params, 300);
    if (!isset($data['results'], $data['total_results']) || !is_array($data['results'])) {
        return null;
    }
    return [
        'entries' => array_map('speciesEntry', $data['results']),
        'total' => (int) $data['total_results'],
    ];
}

function getTaxon(int $id): ?array
{
    $data = requestJson(TAXA_API . '/' . $id, ['locale' => 'en'], 1800);
    return isset($data['results']) && is_array($data['results']) ? $data['results'] : null;
}

function articleParagraphs(string $text): array
{
    $paragraphs = [];
    foreach (preg_split('/\R+/u', trim($text)) ?: [] as $line) {
        $line = trim($line);
        if (!preg_match('/^.{65,650}[.!?]["”’)]*(?=\s|$)/u', $line, $passage)) {
            continue;
        }
        $paragraphs[] = $passage[0];
        if (count($paragraphs) === 2) {
            break;
        }
    }
    return $paragraphs;
}

function wikipediaArticle(?string $url): ?array
{
    $url = httpsUrl(preg_replace('~^http://~i', 'https://', $url ?? ''), ['en.wikipedia.org']);
    $path = $url ? parse_url($url, PHP_URL_PATH) : null;
    if (!$path || !str_starts_with($path, '/wiki/')) {
        return null;
    }
    $data = requestJson('https://en.wikipedia.org/w/api.php', [
        'action' => 'query', 'format' => 'json', 'formatversion' => 2,
        'prop' => 'extracts|info|pageprops', 'ppprop' => 'disambiguation',
        'inprop' => 'url', 'redirects' => 1, 'explaintext' => 1, 'exsectionformat' => 'wiki',
        'titles' => rawurldecode(substr($path, 6)),
    ], 86400);
    $page = $data['query']['pages'][0] ?? [];
    if (empty($page['extract']) || isset($page['pageprops']['disambiguation'])) {
        return null;
    }

    $parts = preg_split('/^={2,}\h*(.+?)\h*={2,}\h*$/mu', $page['extract'], -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!$parts) {
        return null;
    }
    $lead = articleParagraphs($parts[0]);
    $topics = [
        'appearance' => ['description', 'characteristics', 'physical description', 'morphology', 'identification'],
        'habitat' => ['distribution and habitat', 'distribution and ecology', 'distribution and growth', 'habitat and distribution', 'range and habitat', 'habitat', 'distribution'],
        'diet' => ['diet', 'feeding', 'food and feeding', 'food habits', 'adult food sources', 'larval host plants'],
        'behavior' => ['behaviour and ecology', 'behavior and ecology', 'behaviour', 'behavior', 'flight and migration', 'migration', 'ecology'],
        'life-cycle' => ['life cycle', 'life history', 'reproduction', 'breeding', 'reproduction and development'],
        'conservation' => ['status and conservation', 'conservation status', 'conservation', 'predators and threats', 'threats'],
    ];
    $sections = [];
    for ($index = 1; $index + 1 < count($parts); $index += 2) {
        $heading = trim($parts[$index]);
        foreach ($topics as $id => $headings) {
            if (isset($sections[$id]) || !in_array(strtolower($heading), $headings, true)) {
                continue;
            }
            $paragraphs = articleParagraphs($parts[$index + 1]);
            if ($paragraphs) {
                $sections[$id] = ['title' => $heading, 'paragraphs' => $paragraphs];
            }
        }
    }
    return [
        'url' => httpsUrl($page['fullurl'] ?? null, ['en.wikipedia.org']) ?? $url,
        'lead' => $lead,
        'sections' => array_replace(array_intersect_key($topics, $sections), $sections),
    ];
}

function globalConservationStatus(array $statuses): ?array
{
    $labels = [
        'LC' => 'Least Concern', 'NT' => 'Near Threatened', 'VU' => 'Vulnerable',
        'EN' => 'Endangered', 'CR' => 'Critically Endangered', 'EW' => 'Extinct in the Wild',
        'EX' => 'Extinct', 'DD' => 'Data Deficient',
    ];
    foreach ($statuses as $status) {
        $label = $labels[strtoupper($status['status'] ?? '')] ?? null;
        if ($label && ($status['authority'] ?? '') === 'IUCN Red List' && empty($status['place'])) {
            return [
                'label' => $label,
                'url' => httpsUrl($status['url'] ?? null, ['www.iucnredlist.org', 'iucnredlist.org']),
            ];
        }
    }
    return null;
}

function unsplashPhoto(array $photo, array $entry): ?array
{
    $description = implode(' ', [$photo['description'] ?? '', $photo['alt_description'] ?? '', $photo['slug'] ?? '']);
    $normal = static fn (string $name): string => trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name));
    $description = ' ' . $normal($description) . ' ';
    if (stripos($description, ' ' . $normal($entry['scientific']) . ' ') === false
        && stripos($description, ' ' . $normal($entry['name']) . ' ') === false) {
        return null;
    }

    $imageHosts = ['images.unsplash.com', 'plus.unsplash.com'];
    $url = httpsUrl($photo['urls']['regular'] ?? null, $imageHosts);
    $thumb = httpsUrl($photo['urls']['small'] ?? null, $imageHosts);
    $author = httpsUrl($photo['user']['links']['html'] ?? null, ['unsplash.com']);
    if (!$url || !$author || empty($photo['user']['name'])) {
        return null;
    }
    $referral = 'utm_source=life_encyclopedia&utm_medium=referral';
    return [
        'url' => $url, 'thumb' => $thumb ?? $url, 'credit' => $photo['user']['name'],
        'source' => $author . (str_contains($author, '?') ? '&' : '?') . $referral,
        'platform' => 'https://unsplash.com/?' . $referral,
    ];
}

function unsplashPhotos(array $entry): array
{
    $key = trim((string) getenv('UNSPLASH_ACCESS_KEY'));
    if ($key === '') {
        return [];
    }
    foreach (array_unique([$entry['scientific'], $entry['name']]) as $query) {
        $data = requestJson('https://api.unsplash.com/search/photos', [
            'query' => $query, 'per_page' => GALLERY_SIZE, 'content_filter' => 'high',
        ], 86400, ['Authorization: Client-ID ' . $key]);
        if (!isset($data['results'])) {
            return [];
        }
        $photos = array_values(array_filter(array_map(
            static fn (array $photo) => unsplashPhoto($photo, $entry),
            $data['results']
        )));
        if ($photos) {
            return $photos;
        }
    }
    return [];
}

function commonsPhotos(string $scientificName): array
{
    $data = requestJson('https://commons.wikimedia.org/w/api.php', [
        'action' => 'query', 'format' => 'json', 'formatversion' => 2, 'generator' => 'search',
        'gsrnamespace' => 6, 'gsrlimit' => 12, 'gsrsearch' => 'intitle:"' . str_replace('"', '', $scientificName) . '" filetype:bitmap',
        'prop' => 'imageinfo', 'iiprop' => 'url|extmetadata|mime', 'iiurlwidth' => 960,
        'iiextmetadatafilter' => 'Artist|LicenseShortName|LicenseUrl',
    ], 86400);
    $files = $data['query']['pages'] ?? [];
    usort($files, static fn ($a, $b) => ($a['index'] ?? 0) <=> ($b['index'] ?? 0));
    $photos = [];
    foreach ($files as $file) {
        $info = $file['imageinfo'][0] ?? [];
        $meta = $info['extmetadata'] ?? [];
        $license = $meta['LicenseShortName']['value'] ?? '';
        if (!preg_match('/^(CC0|CC BY(?:-SA)? [\d.]+(?: [A-Z]{2})?|Public domain)$/i', $license)
            || !in_array($info['mime'] ?? null, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            continue;
        }
        $url = httpsUrl($info['thumburl'] ?? null, ['thumb.wikimedia.org', 'upload.wikimedia.org']);
        $source = httpsUrl($info['descriptionurl'] ?? null, ['commons.wikimedia.org']);
        if (!$url || !$source) {
            continue;
        }
        $artist = plainText($meta['Artist']['value'] ?? '');
        if ($artist === '' && preg_match('/^CC BY/i', $license)) {
            continue;
        }
        $photos[] = [
            'url' => $url, 'thumb' => $url, 'source' => $source,
            'credit' => implode(' · ', array_filter([$artist, $license, 'Wikimedia Commons'])),
        ];
    }
    return $photos;
}

function speciesPhotos(array $entry, ?array $taxon, int $limit): array
{
    $photos = [];
    if ($entry['photo']) {
        $photos[] = $entry['photo'];
    } else {
        $photos = unsplashPhotos($entry);
    }
    if (count($photos) < $limit) {
        foreach ($taxon['taxon_photos'] ?? [] as $item) {
            $photo = taxonPhoto($item['photo'] ?? null);
            if ($photo && !in_array($photo['source'], array_column($photos, 'source'), true)) {
                $photos[] = $photo;
            }
        }
    }
    if (count($photos) < $limit) {
        $photos = [...$photos, ...commonsPhotos($entry['scientific'])];
    }
    return array_slice($photos, 0, $limit);
}
