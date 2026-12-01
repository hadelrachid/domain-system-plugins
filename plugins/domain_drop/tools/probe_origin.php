<?php

declare(strict_types=1);

/**
 * DomainDrop — Sonda de origem do estoque (diagnóstico, somente leitura).
 *
 * Responde, com dados REAIS da API do AliExpress, às perguntas que o código não consegue responder sozinho:
 *   1. O filtro ship_from_country da busca é respeitado? (BR vs. sem filtro vs. CN)
 *   2. Em qual campo (se algum) a origem física aparece: na busca, no product.get, por SKU, no frete?
 *   3. Quantos itens têm evidência de origem BR, CN ou nenhuma?
 *
 * Não grava no banco nem altera configuração. Faz ~(4 + 2·N) chamadas à API (N = --top, padrão 5).
 * Os JSONs brutos ficam em <out>/raw/ para você (ou uma IA) inspecionar.
 *
 * Uso:
 *   php tools/probe_origin.php --keyword="fone bluetooth" [--category-id=44] [--top=5]
 *        [--config=/caminho/config/plugins/domain_drop.json] [--out=/tmp/probe] [--product=1005001234567890]
 *   php tools/probe_origin.php --selftest        # valida a análise com dados sintéticos, sem rede
 */

use DomainSystem\Plugins\domain_drop\ValueObjects\AliExpressToken;

/** Análise pura (sem rede) — testável offline. */
final class OriginProbe
{
    private const KEY_REGEX = '/ship|from|origin|country|local|warehouse|flag|tag|deliver|logis|seller|store|location|region|cross|choice/i';
    private const SKU_PROP_REGEX = '/ships?\s*from|enviado\s*de|envio\s*de|origem|despachado|local\s*de\s*envio|país\s*de\s*envio|warehouse|armaz/iu';

    /** @return array<int, array<string, mixed>> */
    public static function extractSearchItems(array $resp): array
    {
        $un = AliExpressToken::unwrapPayload($resp);
        $data = $un['data'] ?? ($resp['data'] ?? ($un['result'] ?? ($resp['result'] ?? [])));
        $raw = is_array($data) ? ($data['products'] ?? ($un['products'] ?? [])) : [];
        if (is_array($raw) && isset($raw['traffic_product_d_t_o'])) {
            $items = $raw['traffic_product_d_t_o'];
        } elseif (is_array($raw) && isset($raw['product'])) {
            $items = $raw['product'];
        } else {
            $items = $raw;
        }
        if (!is_array($items) || $items === []) {
            $items = self::findList($resp, ['traffic_product_d_t_o', 'product', 'products']) ?? [];
        }
        if (isset($items['itemId']) || isset($items['item_id']) || isset($items['product_id'])) {
            $items = [$items]; // lista de um único item que veio sem envelope de array
        }
        return array_values(array_filter($items, 'is_array'));
    }

    /** @return array<int, mixed>|null */
    private static function findList(mixed $node, array $keys): ?array
    {
        if (!is_array($node)) {
            return null;
        }
        foreach ($keys as $k) {
            if (isset($node[$k]) && is_array($node[$k]) && array_is_list($node[$k]) && $node[$k] !== []) {
                return $node[$k];
            }
        }
        foreach ($node as $child) {
            $found = self::findList($child, $keys);
            if ($found !== null) {
                return $found;
            }
        }
        return null;
    }

    public static function itemId(array $it): string
    {
        return (string)($it['itemId'] ?? ($it['item_id'] ?? ($it['product_id'] ?? ($it['productId'] ?? ''))));
    }

    /**
     * Varre recursivamente e agrega caminhos de chaves "suspeitas de origem".
     * @param array<string, array{count:int, samples:array<int,string>}> $acc
     */
    public static function scanKeys(mixed $node, string $path, array &$acc): void
    {
        if (is_array($node)) {
            foreach ($node as $k => $v) {
                $seg = is_int($k) ? '[]' : (string)$k;
                self::scanKeys($v, $path === '' ? $seg : ($seg === '[]' ? $path . '[]' : $path . '.' . $seg), $acc);
            }
            return;
        }
        $last = substr($path, (int)strrpos($path, '.') + ($path !== '' && strrpos($path, '.') !== false ? 1 : 0));
        $leafKey = rtrim($last, '[]');
        if ($leafKey === '' || !preg_match(self::KEY_REGEX, $leafKey)) {
            return;
        }
        $val = is_bool($node) ? ($node ? 'true' : 'false') : (string)$node;
        $acc[$path] ??= ['count' => 0, 'samples' => []];
        $acc[$path]['count']++;
        if (count($acc[$path]['samples']) < 4 && !in_array($val, $acc[$path]['samples'], true)) {
            $acc[$path]['samples'][] = mb_substr($val, 0, 60);
        }
    }

    /**
     * Procura propriedades de SKU do tipo "Ships From / Enviado de".
     * @return array<int, array{sku_id:string, name:string, value:string}>
     */
    public static function findSkuOriginProps(mixed $node, string $skuId = ''): array
    {
        $found = [];
        if (!is_array($node)) {
            return $found;
        }
        if (isset($node['sku_id']) && is_scalar($node['sku_id'])) {
            $skuId = (string)$node['sku_id'];
        }
        $name = $node['sku_property_name'] ?? ($node['property_name'] ?? null);
        if (is_string($name) && preg_match(self::SKU_PROP_REGEX, $name)) {
            $value = $node['property_value_definition_name'] ?? ($node['sku_property_value'] ?? ($node['property_value'] ?? ''));
            $found[] = ['sku_id' => $skuId, 'name' => $name, 'value' => is_scalar($value) ? (string)$value : json_encode($value)];
        }
        foreach ($node as $child) {
            if (is_array($child)) {
                array_push($found, ...self::findSkuOriginProps($child, $skuId));
            }
        }
        return $found;
    }

    /**
     * Opções de frete com o país de despacho, em qualquer profundidade.
     * @return array<int, string>  valores de ship_from_country encontrados
     */
    public static function freightShipFrom(mixed $node): array
    {
        $out = [];
        if (!is_array($node)) {
            return $out;
        }
        foreach ($node as $k => $v) {
            if (is_string($k) && preg_match('/^ship_?from(_?country)?$/i', $k) && is_scalar($v)) {
                $out[] = strtoupper(trim((string)$v));
            } elseif (is_array($v)) {
                array_push($out, ...self::freightShipFrom($v));
            }
        }
        return $out;
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array{total:int, BR:int, CN:int, UNKNOWN:int, other:int}
     */
    public static function classify(array $items, object $resolver): array
    {
        $c = ['total' => count($items), 'BR' => 0, 'CN' => 0, 'UNKNOWN' => 0, 'other' => 0];
        foreach ($items as $it) {
            $o = $resolver->resolve($it, (string)($it['title'] ?? ($it['product_title'] ?? '')));
            $c[in_array($o, ['BR', 'CN', 'UNKNOWN'], true) ? $o : 'other']++;
        }
        return $c;
    }

    /** @param array<int,string> $a @param array<int,string> $b */
    public static function overlap(array $a, array $b): float
    {
        if ($a === [] || $b === []) {
            return 0.0;
        }
        return count(array_intersect($a, $b)) / max(1, min(count($a), count($b)));
    }

    /**
     * Veredito sobre o filtro: ele muda o conjunto devolvido?
     * @param array<int,string> $idsBr @param array<int,string> $idsAll
     */
    public static function filterVerdict(array $idsBr, array $idsAll, array $clsBr, array $clsAll): string
    {
        if ($idsBr === [] || $idsAll === []) {
            return 'INCONCLUSIVO: uma das buscas voltou vazia (veja os erros acima e os arquivos raw/).';
        }
        $ov = self::overlap($idsBr, $idsAll);
        $brShareFiltered = $clsBr['total'] > 0 ? $clsBr['BR'] / $clsBr['total'] : 0.0;
        $brShareAll = $clsAll['total'] > 0 ? $clsAll['BR'] / $clsAll['total'] : 0.0;
        if ($ov >= 0.95 && abs($brShareFiltered - $brShareAll) < 0.05) {
            return sprintf('FILTRO IGNORADO: com e sem ship_from_country=BR voltam praticamente os mesmos itens (sobreposição %.0f%%).', $ov * 100);
        }
        if ($clsBr['total'] > 0 && $clsBr['BR'] === 0) {
            return 'FILTRO MUDA O CONJUNTO, MAS NENHUM ITEM TEM EVIDÊNCIA DE BR NA BUSCA: a origem precisa ser lida em product.get/frete.';
        }
        return sprintf('FILTRO PARECE FUNCIONAR: %.0f%% dos itens filtrados têm evidência BR (sem filtro: %.0f%%).', $brShareFiltered * 100, $brShareAll * 100);
    }
}

// ============================================================================ CLI

if (PHP_SAPI !== 'cli' || !isset($argv[0]) || realpath($argv[0]) !== __FILE__) {
    return; // incluído como biblioteca (ex.: pelos testes)
}

$pluginRoot = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($pluginRoot): void {
    $prefix = 'DomainSystem\\Plugins\\domain_drop\\';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        $f = $pluginRoot . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($f)) {
            require_once $f;
        }
    }
});

$opt = getopt('', ['keyword:', 'category-id:', 'top:', 'config:', 'out:', 'product:', 'selftest', 'help']);

if (isset($opt['help'])) {
    echo "Veja o cabeçalho de tools/probe_origin.php\n";
    exit(0);
}

$resolver = new \DomainSystem\Plugins\domain_drop\Services\WarehouseOriginResolver();

// ---------------------------------------------------------------- selftest (sem rede)
if (isset($opt['selftest'])) {
    $f = 0;
    $t = static function (string $n, bool $ok) use (&$f): void { echo ($ok ? "PASS " : "FAIL ") . $n . "\n"; $f += $ok ? 0 : 1; };

    $search = ['result' => ['data' => ['products' => ['traffic_product_d_t_o' => [
        ['itemId' => 1, 'title' => 'A', 'ship_from_country' => 'BR', 'sellingPoints' => [['source' => 'local_flag']]],
        ['itemId' => 2, 'title' => 'B', 'store_country_code' => 'BR'],
        ['itemId' => 3, 'title' => 'C'],
    ]]]]];
    $items = OriginProbe::extractSearchItems($search);
    $t('extrai 3 itens da busca', count($items) === 3);
    $cls = OriginProbe::classify($items, $resolver);
    $t('classifica 1 BR e 2 UNKNOWN (store_country não conta)', $cls['BR'] === 1 && $cls['UNKNOWN'] === 2);

    $acc = [];
    foreach ($items as $it) { OriginProbe::scanKeys($it, '', $acc); }
    $t('descobre ship_from_country e store_country_code', isset($acc['ship_from_country'], $acc['store_country_code']));

    $pg = ['result' => ['ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => [
        ['sku_id' => 'S1', 'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [
            ['sku_property_name' => 'Ships From', 'sku_property_value' => 'BRAZIL']]]],
        ['sku_id' => 'S2', 'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [
            ['sku_property_name' => 'Ships From', 'sku_property_value' => 'CHINA'],
            ['sku_property_name' => 'Color', 'sku_property_value' => 'Red']]]],
    ]]]];
    $sp = OriginProbe::findSkuOriginProps($pg);
    $t('acha "Ships From" por SKU (2 SKUs)', count($sp) === 2 && $sp[0]['sku_id'] === 'S1' && $sp[1]['value'] === 'CHINA');

    $fr = ['delivery_options' => [['code' => 'X', 'ship_from_country' => 'BR'], ['code' => 'Y', 'ship_from_country' => 'cn']]];
    $t('lê ship_from_country do frete', OriginProbe::freightShipFrom($fr) === ['BR', 'CN']);

    $same = OriginProbe::filterVerdict(['1', '2', '3'], ['1', '2', '3'], ['total' => 3, 'BR' => 0, 'CN' => 0, 'UNKNOWN' => 3, 'other' => 0], ['total' => 3, 'BR' => 0, 'CN' => 0, 'UNKNOWN' => 3, 'other' => 0]);
    $t('veredito: filtro ignorado', str_starts_with($same, 'FILTRO IGNORADO'));
    $ok = OriginProbe::filterVerdict(['1', '2'], ['3', '4', '5'], ['total' => 2, 'BR' => 2, 'CN' => 0, 'UNKNOWN' => 0, 'other' => 0], ['total' => 3, 'BR' => 0, 'CN' => 1, 'UNKNOWN' => 2, 'other' => 0]);
    $t('veredito: filtro funciona', str_starts_with($ok, 'FILTRO PARECE FUNCIONAR'));
    $blind = OriginProbe::filterVerdict(['1', '2'], ['3', '4', '5'], ['total' => 2, 'BR' => 0, 'CN' => 0, 'UNKNOWN' => 2, 'other' => 0], ['total' => 3, 'BR' => 0, 'CN' => 0, 'UNKNOWN' => 3, 'other' => 0]);
    $t('veredito: muda conjunto mas sem evidência na busca', str_contains($blind, 'NENHUM ITEM TEM EVIDÊNCIA'));
    $empty = OriginProbe::filterVerdict([], ['1'], ['total' => 0, 'BR' => 0, 'CN' => 0, 'UNKNOWN' => 0, 'other' => 0], ['total' => 1, 'BR' => 0, 'CN' => 0, 'UNKNOWN' => 1, 'other' => 0]);
    $t('veredito: inconclusivo com busca vazia', str_starts_with($empty, 'INCONCLUSIVO'));

    echo $f === 0 ? "\nSelftest OK\n" : "\nSelftest FALHOU ({$f})\n";
    exit($f === 0 ? 0 : 1);
}

// ---------------------------------------------------------------- execução real
$keyword = trim((string)($opt['keyword'] ?? ''));
if ($keyword === '') {
    fwrite(STDERR, "Informe --keyword=\"termo\" (ex.: --keyword=\"fone bluetooth\"). Use --help ou veja o cabeçalho.\n");
    exit(2);
}
$top = max(1, min(15, (int)($opt['top'] ?? 5)));

$candidates = array_filter([
    $opt['config'] ?? null,
    getenv('DOMAIN_SYSTEM_ROOT') ? getenv('DOMAIN_SYSTEM_ROOT') . '/config/plugins/domain_drop.json' : null,
    dirname($pluginRoot, 2) . '/config/plugins/domain_drop.json',
    dirname($pluginRoot, 3) . '/config/plugins/domain_drop.json',
    dirname($pluginRoot, 4) . '/config/plugins/domain_drop.json',
]);
$configFile = null;
foreach ($candidates as $c) {
    if (is_string($c) && is_file($c)) { $configFile = $c; break; }
}
if ($configFile === null) {
    fwrite(STDERR, "Config não encontrada. Passe --config=/caminho/config/plugins/domain_drop.json\n");
    exit(2);
}
$cfg = json_decode((string)file_get_contents($configFile), true);
if (!is_array($cfg) || trim((string)($cfg['app_key'] ?? '')) === '' || trim((string)($cfg['app_secret'] ?? '')) === '') {
    fwrite(STDERR, "app_key/app_secret ausentes em {$configFile}\n");
    exit(2);
}

$token = trim((string)($cfg['access_token'] ?? ''));
$client = new \DomainSystem\Plugins\domain_drop\Services\AliExpressApiClient(
    (string)$cfg['app_key'],
    (string)$cfg['app_secret'],
    (string)($cfg['gateway_url'] ?? 'https://api-sg.aliexpress.com/sync'),
    20,
    $token !== '' ? $token : null
);

$out = rtrim((string)($opt['out'] ?? (sys_get_temp_dir() . '/domaindrop_probe_' . date('Ymd_His'))), '/');
@mkdir($out . '/raw', 0775, true);
$report = [];
$say = static function (string $line) use (&$report): void { $report[] = $line; echo $line . "\n"; };
$dump = static function (string $name, mixed $data) use ($out): void {
    file_put_contents($out . '/raw/' . $name . '.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
};

$say("# Sonda de origem — " . date('c'));
$say("Palavra-chave: `{$keyword}` | token OAuth: " . ($token !== '' ? 'presente' : 'AUSENTE') . " | saída: {$out}");
$say('');

// 1) Feeds
$say('## 1. Feeds disponíveis (aliexpress.ds.feedname.get)');
try {
    $feedRaw = $client->execute('aliexpress.ds.feedname.get', [], $token !== '' ? $token : null);
    $dump('01_feedname', $feedRaw);
    $say('```');
    $say(mb_substr(json_encode($feedRaw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 800));
    $say('```');
    $say('Procure por feeds que sugiram estoque local (ex.: "local", "BR", "Brazil").');
} catch (Throwable $e) {
    $say('ERRO: ' . $e->getMessage());
}
$say('');

// 2) Buscas comparativas
$say('## 2. O filtro ship_from_country é respeitado?');
$base = ['keyword' => $keyword, 'local' => 'pt_BR', 'country_code' => 'BR', 'currency' => 'BRL',
         'sort_by' => 'orders,desc', 'page_size' => '40', 'page_index' => '1'];
if (!empty($opt['category-id'])) {
    $base['category_id'] = (string)$opt['category-id'];
}
$variants = ['BR' => ['ship_from_country' => 'BR'], 'ALL' => [], 'CN' => ['ship_from_country' => 'CN']];
$sets = [];
$byId = [];
foreach ($variants as $label => $extra) {
    $resp = $client->textSearch(array_merge($base, $extra));
    $err = $client->getLastError();
    $dump('02_search_' . $label, $resp);
    $items = OriginProbe::extractSearchItems($resp);
    $sets[$label] = ['items' => $items, 'ids' => array_map([OriginProbe::class, 'itemId'], $items), 'cls' => OriginProbe::classify($items, $resolver)];
    foreach ($items as $it) { $byId[OriginProbe::itemId($it)] ??= $it; }
    $c = $sets[$label]['cls'];
    $say(sprintf('- **%s**: %d itens | evidência BR=%d CN=%d sem evidência=%d%s', $label, $c['total'], $c['BR'], $c['CN'], $c['UNKNOWN'], $err ? " | ERRO API: {$err}" : ''));
}
$say('');
$say('**Veredito:** ' . OriginProbe::filterVerdict($sets['BR']['ids'], $sets['ALL']['ids'], $sets['BR']['cls'], $sets['ALL']['cls']));
$say(sprintf('Sobreposição BR×ALL: %.0f%% | BR×CN: %.0f%%',
    OriginProbe::overlap($sets['BR']['ids'], $sets['ALL']['ids']) * 100,
    OriginProbe::overlap($sets['BR']['ids'], $sets['CN']['ids']) * 100));
$say('');

// 3) Campos de origem na busca
$say('## 3. Campos suspeitos de origem nos itens da BUSCA');
$acc = [];
foreach ($byId as $it) { OriginProbe::scanKeys($it, '', $acc); }
if ($acc === []) {
    $say('Nenhum campo com nome relacionado a origem/envio/loja na resposta da busca.');
} else {
    ksort($acc);
    $say('| campo | ocorrências | exemplos |');
    $say('|---|---|---|');
    foreach ($acc as $path => $info) {
        $say("| `{$path}` | {$info['count']} | " . str_replace('|', '/', implode(' · ', $info['samples'])) . ' |');
    }
}
$say('');

// 4) product.get + frete
$say("## 4. product.get e frete (por item e por SKU)");
$targets = [];
if (!empty($opt['product'])) {
    $targets[] = (string)$opt['product'];
}
foreach (array_slice($sets['BR']['ids'], 0, $top) as $id) {
    if ($id !== '' && !in_array($id, $targets, true)) { $targets[] = $id; }
}
$detailAcc = [];
foreach ($targets as $pid) {
    $say("### Produto {$pid}");
    try {
        $det = $client->getProductDetails($pid, 'pt', 'BRL');
        $dump("04_get_{$pid}", $det);
        $un = AliExpressToken::unwrapPayload($det);
        $res = $un['result'] ?? ($det['result'] ?? $un);
        OriginProbe::scanKeys($res, '', $detailAcc);
        $skuProps = OriginProbe::findSkuOriginProps($res);
        if ($skuProps === []) {
            $say('- product.get: nenhuma propriedade de SKU "Ships From/Enviado de" encontrada.');
        } else {
            foreach ($skuProps as $sp) {
                $say("- product.get SKU `{$sp['sku_id']}`: {$sp['name']} = **{$sp['value']}**");
            }
        }
        $say('- origem segundo o resolver sobre o product.get: **' . $resolver->resolve(is_array($res) ? $res : []) . '**');
    } catch (Throwable $e) {
        $say('- product.get ERRO: ' . $e->getMessage());
    }
    $fr = $client->queryFreight(['productId' => $pid, 'ship_to_country' => 'BR']);
    $dump("04_freight_{$pid}", $fr);
    $origins = array_values(array_unique(OriginProbe::freightShipFrom($fr)));
    $say('- frete (freight.query): ship_from_country = ' . ($origins === [] ? '**não informado**' . ($client->getLastError() ? ' (erro: ' . $client->getLastError() . ')' : '') : '**' . implode(', ', $origins) . '**'));
}
$say('');
$say('### Campos suspeitos de origem no product.get (todos os itens)');
if ($detailAcc === []) {
    $say('Nenhum.');
} else {
    ksort($detailAcc);
    $say('| campo | ocorrências | exemplos |');
    $say('|---|---|---|');
    foreach ($detailAcc as $path => $info) {
        $say("| `{$path}` | {$info['count']} | " . str_replace('|', '/', implode(' · ', $info['samples'])) . ' |');
    }
}
$say('');
$say('## Como ler este relatório');
$say('1. Se o veredito do item 2 for FILTRO IGNORADO, o parâmetro não serve; use a origem lida em product.get/frete.');
$say('2. A fonte confiável de origem é a que aparece **por item/SKU** nas seções 3 e 4 (campo + valor + variação entre itens).');
$say('3. Mande a pasta raw/ (sem as credenciais — elas não são gravadas) para quem for ajustar o WarehouseOriginResolver.');

file_put_contents($out . '/REPORT.md', implode("\n", $report) . "\n");
echo "\nRelatório: {$out}/REPORT.md\nBrutos:    {$out}/raw/\n";
