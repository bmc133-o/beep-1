<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_GET['nxtcur']) && !isset($_GET['u'])) {
    if (isset($_COOKIE['nxtcur'])) {
        $params = $_GET;
        $params['nxtcur'] = $_COOKIE['nxtcur'];
        $queryString = http_build_query($params);
        header("Location: /realresume/?" . $queryString);
        exit;
    } else {
        header("Location: /realresume/cookie/");
        exit;
    }
}

if (isset($_GET['nxtcur'])) {
    // Ensure cookie is set if not already or if different
    if (!isset($_COOKIE['nxtcur']) || $_COOKIE['nxtcur'] !== $_GET['nxtcur']) {
        setcookie('nxtcur', $_GET['nxtcur'], time() + (86400 * 30), '/');
    }
}




// tcl.com/run-resume is a Praivate License project, the code is not open source, but this proxy script is a simple passthrough to allow the resume builder to fetch data from the same domain without CORS issues. It also includes some basic logging and debugging features that can be enabled via query parameters.

$builderBase = 'https://tcl.com';
$allowedDomainSuffix = 'tcl.com';

$debugMode = isset($_GET['debug']) && $_GET['debug'] !== '0';

// Include database configuration for subscription checking
if (file_exists('/var/www/conf/configuration/index.php')) {
    include '/var/www/conf/configuration/index.php';
}

date_default_timezone_set('Asia/Kolkata');

// Check subscription status and store in session
$user_email = null;
$protectEmail = filter_input(INPUT_COOKIE, 'client_email_cookie', FILTER_SANITIZE_SPECIAL_CHARS);
if (!empty($protectEmail)) {
    $user_email = $protectEmail;
}

if (!empty($user_email)) {
    $user_email = trim($user_email);
    
    // Simple subscription check
    if (isset($conn)) {
        $stmt = $conn->prepare("SELECT `subs_sevenday_autorenew` FROM `zpayeesaccount` WHERE `email` = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $user_email);
            $stmt->execute();
            $sub = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            
            if ($sub && !empty($sub['subs_sevenday_autorenew'])) {
                try {
                    $now = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
                    $expiry = new DateTime($sub['subs_sevenday_autorenew'], new DateTimeZone('Asia/Kolkata'));
                    $expiry->add(new DateInterval('P7D'));
                    
                    if ($now <= $expiry) {
                        $_SESSION['has_subscription'] = true;
                    }
                } catch (Exception $e) {
                    // Ignore
                }
            }
        }
    }
}

if ($debugMode && isset($_GET['log']) && $_GET['log'] === '1') {
    $msg = isset($_GET['msg']) && is_string($_GET['msg']) ? $_GET['msg'] : '';
    $msg = substr($msg, 0, 1500);
    if (!isset($_SESSION['builder_debuglog']) || !is_array($_SESSION['builder_debuglog'])) {
        $_SESSION['builder_debuglog'] = [];
    }
    $_SESSION['builder_debuglog'][] = date('c') . ' ' . $msg;
    if (count($_SESSION['builder_debuglog']) > 80) {
        $_SESSION['builder_debuglog'] = array_slice($_SESSION['builder_debuglog'], -80);
    }
    header('Content-Type: text/plain; charset=utf-8');
    echo 'ok';
    exit;
}

if ($debugMode && isset($_GET['showlog']) && $_GET['showlog'] === '1') {
    header('Content-Type: text/plain; charset=utf-8');
    $sid = function_exists('session_id') ? session_id() : '';
    if (isset($_SESSION['builder_debuglog']) && is_array($_SESSION['builder_debuglog']) && count($_SESSION['builder_debuglog']) > 0) {
        echo implode("\n", $_SESSION['builder_debuglog']);
    } else {
        echo 'no logs yet';
        if ($sid !== '') {
            echo "\n" . 'session_id=' . $sid;
        }
        echo "\n" . 'tip: first open /realresume/?debug=1 in the SAME browser, then perform the search, then refresh showlog.';
    }
    exit;
}

if (!function_exists('curl_init')) {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Server error: PHP cURL extension is not enabled.';
    exit;
}

if (isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'POST' && isset($_POST['search'])) {
    header('Content-Type: application/json; charset=utf-8');

    $q = is_string($_POST['search']) ? trim($_POST['search']) : '';
    if ($debugMode) {
        if (!isset($_SESSION['builder_debuglog']) || !is_array($_SESSION['builder_debuglog'])) {
            $_SESSION['builder_debuglog'] = [];
        }
        $_SESSION['builder_debuglog'][] = date('c') . ' mongo_search q=' . substr($q, 0, 200);
        if (count($_SESSION['builder_debuglog']) > 80) {
            $_SESSION['builder_debuglog'] = array_slice($_SESSION['builder_debuglog'], -80);
        }
    }
    if ($q === '' || !extension_loaded('mongodb')) {
        echo json_encode([]);
        exit;
    }

    try {
        $mongoUri = getenv('MONGODB_URI');
        if (!is_string($mongoUri) || trim($mongoUri) === '') {
            $mongoUri = 'mongodb://127.0.0.1:27017';
        }

        if ($debugMode) {
            if (!isset($_SESSION['builder_debuglog']) || !is_array($_SESSION['builder_debuglog'])) {
                $_SESSION['builder_debuglog'] = [];
            }
            $_SESSION['builder_debuglog'][] = date('c') . ' mongo_uri ' . (strpos($mongoUri, 'mongodb+srv://') === 0 ? 'srv' : 'standard');
            if (count($_SESSION['builder_debuglog']) > 80) {
                $_SESSION['builder_debuglog'] = array_slice($_SESSION['builder_debuglog'], -80);
            }
        }

        $manager = new MongoDB\Driver\Manager($mongoUri);
        $query = new MongoDB\Driver\Query(
            ['JobTitle' => ['$regex' => $q, '$options' => 'i']],
            ['limit' => 20]
        );
        $cursor = $manager->executeQuery('interbaba_static._title', $query);

        $out = [];
        foreach ($cursor as $d) {
            if (is_object($d) && isset($d->JobTitle)) {
                $out[] = ['JobTitle' => $d->JobTitle];
            }
        }

        if ($debugMode) {
            if (!isset($_SESSION['builder_debuglog']) || !is_array($_SESSION['builder_debuglog'])) {
                $_SESSION['builder_debuglog'] = [];
            }
            $_SESSION['builder_debuglog'][] = date('c') . ' mongo_results ' . count($out);
            if (count($_SESSION['builder_debuglog']) > 80) {
                $_SESSION['builder_debuglog'] = array_slice($_SESSION['builder_debuglog'], -80);
            }
        }

        echo json_encode($out);
        exit;
    } catch (Throwable $e) {
        if ($debugMode) {
            if (!isset($_SESSION['builder_debuglog']) || !is_array($_SESSION['builder_debuglog'])) {
                $_SESSION['builder_debuglog'] = [];
            }
            $_SESSION['builder_debuglog'][] = date('c') . ' mongo_error ' . substr($e->getMessage(), 0, 500);
            if (count($_SESSION['builder_debuglog']) > 80) {
                $_SESSION['builder_debuglog'] = array_slice($_SESSION['builder_debuglog'], -80);
            }
        }
        echo json_encode([]);
        exit;
    }
}

function base64url_encode($data)
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function host_allowed($nxtcur, $allowedSuffix)
{
    $parts = parse_url($nxtcur);
    if (!is_array($parts) || !isset($parts['host'])) {
        return false;
    }
    $host = strtolower($parts['host']);
    $suffix = strtolower($allowedSuffix);
    if ($host === $suffix) {
        return true;
    }
    return substr($host, -1 - strlen($suffix)) === '.' . $suffix;
}

function normalize_builder_target($nxtcur, $builderBase, $token)
{
    $parts = parse_url($nxtcur);
    if (!is_array($parts) || !isset($parts['host'])) {
        return $nxtcur;
    }
    $path = isset($parts['path']) ? $parts['path'] : '';
    if ($path === '/realresume' || $path === '/realresume/' || $path === '/realresume/index.php') {
        return $builderBase . '/run-resume/?nxtcur=' . rawurlencode($token);
    }
    if ($path === '/realresume/index.php') {
        return $builderBase . '/run-resume/?nxtcur=' . rawurlencode($token);
    }
    return $nxtcur;
}

function base64url_decode($data)
{
    $b64 = strtr($data, '-_', '+/');
    $pad = strlen($b64) % 4;
    if ($pad) {
        $b64 .= str_repeat('=', 4 - $pad);
    }
    return base64_decode($b64);
}

function resolve_url($baseUrl, $maybeRelative)
{
    if ($maybeRelative === '' || $maybeRelative === null) {
        return $baseUrl;
    }

    if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $maybeRelative)) {
        return $maybeRelative;
    }

    if (strpos($maybeRelative, '//') === 0) {
        $baseParts = parse_url($baseUrl);
        $scheme = isset($baseParts['scheme']) ? $baseParts['scheme'] : 'https';
        return $scheme . ':' . $maybeRelative;
    }

    $baseParts = parse_url($baseUrl);
    $scheme = isset($baseParts['scheme']) ? $baseParts['scheme'] : 'https';
    $host = isset($baseParts['host']) ? $baseParts['host'] : '';
    $port = isset($baseParts['port']) ? ':' . $baseParts['port'] : '';
    $basePath = isset($baseParts['path']) ? $baseParts['path'] : '/';

    if (strpos($maybeRelative, '/') === 0) {
        return $scheme . '://' . $host . $port . $maybeRelative;
    }

    $dir = preg_replace('#/[^/]*$#', '/', $basePath);
    $path = $dir . $maybeRelative;
    $path = preg_replace('#/\./#', '/', $path);
    while (strpos($path, '../') !== false) {
        $path = preg_replace('#/(?!\.\./)[^/]+/\.\./#', '/', $path);
        if ($path === $dir . $maybeRelative) {
            break;
        }
    }

    return $scheme . '://' . $host . $port . $path;
}

function sanitize_target_url_for_curl($url)
{
    if (!is_string($url) || $url === '') {
        return $url;
    }
    // Remove control characters and ensure spaces are percent-encoded.
    $url = preg_replace('/[\x00-\x1F\x7F]/', '', $url);
    $url = str_replace(' ', '%20', $url);
    return $url;
}

function proxy_url($absoluteUrl)
{
    $self = strtok($_SERVER['REQUEST_URI'], '?');
    $debug = isset($_GET['debug']) && $_GET['debug'] !== '0';
    $prefix = $debug ? '?debug=1&u=' : '?u=';
    return $self . $prefix . rawurlencode(base64url_encode($absoluteUrl));
}

function proxy_self_base()
{
    $self = strtok($_SERVER['REQUEST_URI'], '?');
    $debug = isset($_GET['debug']) && $_GET['debug'] !== '0';
    return $self . ($debug ? '?debug=1&u=' : '?u=');
}

function proxy_log_url_base()
{
    $self = strtok($_SERVER['REQUEST_URI'], '?');
    return $self . '?debug=1&log=1&msg=';
}


if (!isset($_GET['nxtcur']) || $_GET['nxtcur'] === '') {
    if (isset($_COOKIE['nxtcur'])) {
        $token = $_COOKIE['nxtcur'];
    } else {
        $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $token = substr(str_shuffle($characters), 0, 7);
    }
} else {
    $token = $_GET['nxtcur'];
}

if (isset($_GET['u']) && is_string($_GET['u']) && $_GET['u'] !== '') {
    $decoded = base64url_decode($_GET['u']);
    $targetUrl = is_string($decoded) ? $decoded : '';
} else {
    $targetUrl = $builderBase . '/run-resume/?nxtcur=' . rawurlencode($token);
}

$targetUrl = normalize_builder_target($targetUrl, $builderBase, $token);

$passthrough = $_GET;
unset($passthrough['u']);
unset($passthrough['debug']);
unset($passthrough['log']);
unset($passthrough['showlog']);
unset($passthrough['msg']);
unset($passthrough['nxtcur']); // Don't append nxtcur again as it's already in targetUrl
if (!empty($passthrough)) {
    $qs = http_build_query($passthrough);
    if ($qs !== '') {
        $targetUrl .= (strpos($targetUrl, '?') !== false ? '&' : '?') . $qs;
    }
}

if ($targetUrl === '' || !host_allowed($targetUrl, $allowedDomainSuffix)) {
    $targetUrl = $builderBase . '/run-resume/?nxtcur=' . rawurlencode($token);
}

$targetUrl = sanitize_target_url_for_curl($targetUrl);

// Pass client email to run-resume/section/_a/ if available
if ((strpos($targetUrl, '/run-resume/_a/') !== false || strpos($targetUrl, '/section/_a/') !== false) && isset($_COOKIE['client_email_cookie']) && $_COOKIE['client_email_cookie'] !== '') {
    $emailParam = 'email=' . rawurlencode($_COOKIE['client_email_cookie']);
    $targetUrl .= (strpos($targetUrl, '?') !== false ? '&' : '?') . $emailParam;
}



if (!isset($_SESSION['builder_cookiejar']) || !is_array($_SESSION['builder_cookiejar'])) {
    $_SESSION['builder_cookiejar'] = [];
}

$cookieHeaderParts = [];
foreach ($_SESSION['builder_cookiejar'] as $ck => $cv) {
    $cookieHeaderParts[] = $ck . '=' . $cv;
}
$cookieHeader = implode('; ', $cookieHeaderParts);

$ch = curl_init($targetUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HEADER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
curl_setopt($ch, CURLOPT_TIMEOUT, 20);
curl_setopt($ch, CURLOPT_REFERER, $targetUrl);

$headers = [
    'User-Agent: ' . (isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : 'Mozilla/5.0'),
    'Accept: ' . (isset($_SERVER['HTTP_ACCEPT']) ? $_SERVER['HTTP_ACCEPT'] : 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'),
];

if (isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) && is_string($_SERVER['HTTP_ACCEPT_LANGUAGE']) && trim($_SERVER['HTTP_ACCEPT_LANGUAGE']) !== '') {
    $headers[] = 'Accept-Language: ' . trim($_SERVER['HTTP_ACCEPT_LANGUAGE']);
}

if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && is_string($_SERVER['HTTP_X_REQUESTED_WITH']) && trim($_SERVER['HTTP_X_REQUESTED_WITH']) !== '') {
    $headers[] = 'X-Requested-With: ' . trim($_SERVER['HTTP_X_REQUESTED_WITH']);
}

// Some upstream endpoints may validate CSRF based on Origin/Referer.
$headers[] = 'Origin: ' . $builderBase;
// Add session and email cookies to the curl request
// This ensures /run-resume/ receives the same authentication context
$sessionCookies = [];

// Get session email
if (!empty($_SESSION['valid_email'])) {
    $sessionCookies['valid_email_session'] = $_SESSION['valid_email'];
}

// Get email from cookies
$protectEmail = filter_input(INPUT_COOKIE, 'client_email_cookie', FILTER_SANITIZE_SPECIAL_CHARS);
if (!empty($protectEmail)) {
    $sessionCookies['client_email_cookie'] = $protectEmail;
}

// Get Google email from cookies
$googleEmail = filter_input(INPUT_COOKIE, 'google_email_cookie', FILTER_SANITIZE_SPECIAL_CHARS);
if (!empty($googleEmail)) {
    $sessionCookies['google_email_cookie'] = $googleEmail;
}

// Build complete cookie header with both existing session cookies and email info
$allCookies = [];
if ($cookieHeader !== '') {
    $allCookies[] = $cookieHeader;
}

// Add email cookies to the request
foreach ($sessionCookies as $cookieName => $cookieValue) {
    $allCookies[] = $cookieName . '=' . urlencode($cookieValue);
}

$completeCookieHeader = implode('; ', $allCookies);

if ($completeCookieHeader !== '') {
    $headers[] = 'Cookie: ' . $completeCookieHeader;
}

$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
if ($method === 'POST') {
    curl_setopt($ch, CURLOPT_POST, true);
    $rawBody = file_get_contents('php://input');
    if (!is_string($rawBody)) {
        $rawBody = '';
    }
    curl_setopt($ch, CURLOPT_POSTFIELDS, $rawBody);

    $incomingContentType = '';
    if (isset($_SERVER['CONTENT_TYPE']) && is_string($_SERVER['CONTENT_TYPE'])) {
        $incomingContentType = trim($_SERVER['CONTENT_TYPE']);
    } elseif (isset($_SERVER['HTTP_CONTENT_TYPE']) && is_string($_SERVER['HTTP_CONTENT_TYPE'])) {
        $incomingContentType = trim($_SERVER['HTTP_CONTENT_TYPE']);
    }
    if ($incomingContentType !== '') {
        $headers[] = 'Content-Type: ' . $incomingContentType;
    }
}

curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

if ($debugMode) {
    if (!isset($_SESSION['builder_debuglog']) || !is_array($_SESSION['builder_debuglog'])) {
        $_SESSION['builder_debuglog'] = [];
    }
    $_SESSION['builder_debuglog'][] = date('c') . ' proxy_request ' . $method . ' ' . $targetUrl;
    if (count($_SESSION['builder_debuglog']) > 80) {
        $_SESSION['builder_debuglog'] = array_slice($_SESSION['builder_debuglog'], -80);
    }
}

$raw = curl_exec($ch);
if ($raw === false) {
    $err = curl_error($ch);
    curl_close($ch);
    if ($debugMode) {
        if (!isset($_SESSION['builder_debuglog']) || !is_array($_SESSION['builder_debuglog'])) {
            $_SESSION['builder_debuglog'] = [];
        }
        $_SESSION['builder_debuglog'][] = date('c') . ' curl_error ' . $err;
        if (count($_SESSION['builder_debuglog']) > 80) {
            $_SESSION['builder_debuglog'] = array_slice($_SESSION['builder_debuglog'], -80);
        }
    }
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Unable to fetch data';
    if ($err !== '') {
        echo "\n" . $err;
    }
    exit;
}

$headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
$rawHeaders = substr($raw, 0, $headerSize);
$body = substr($raw, $headerSize);
$status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($debugMode) {
    if (!isset($_SESSION['builder_debuglog']) || !is_array($_SESSION['builder_debuglog'])) {
        $_SESSION['builder_debuglog'] = [];
    }
    $_SESSION['builder_debuglog'][] = date('c') . ' proxy_response ' . $status;
    if (count($_SESSION['builder_debuglog']) > 80) {
        $_SESSION['builder_debuglog'] = array_slice($_SESSION['builder_debuglog'], -80);
    }
}

$contentType = 'text/html; charset=utf-8';
$lines = preg_split("/\r\n|\n|\r/", $rawHeaders);
foreach ($lines as $line) {
    if (stripos($line, 'Content-Type:') === 0) {
        $contentType = trim(substr($line, strlen('Content-Type:')));
    }
    if (stripos($line, 'Set-Cookie:') === 0) {
        $cookieStr = trim(substr($line, strlen('Set-Cookie:')));
        $pair = explode(';', $cookieStr, 2);
        $kv = explode('=', $pair[0], 2);
        if (count($kv) === 2) {
            $name = trim($kv[0]);
            $val = trim($kv[1]);
            if ($name !== '') {
                $_SESSION['builder_cookiejar'][$name] = $val;
            }
        }
    }
}

// Handle redirects by rewriting Location to our proxy URL.
foreach ($lines as $line) {
    if (stripos($line, 'Location:') === 0) {
        $loc = trim(substr($line, strlen('Location:')));
        $absLoc = resolve_url($targetUrl, $loc);
        header('Location: ' . proxy_url($absLoc), true, 302);
        exit;
    }
}

header('Content-Type: ' . $contentType);

// Only rewrite HTML; for assets/binary just return as-is.
if (stripos($contentType, 'text/html') === false) {
    echo $body;
    exit;
}

$currentUrl = $targetUrl;

$body = preg_replace(
    '/<meta\s+http-equiv=("|\')Content-Security-Policy\1[^>]*>/i',
    '',
    $body
);

$body = preg_replace('/<b>\s*(Warning|Notice)\s*<\/b>:\s*[^<]*<br\s*\/?\s*>/i', '', $body);
$body = preg_replace('/<br\s*\/?\s*>\s*<b>\s*(Warning|Notice)\s*<\/b>:\s*[^<]*/i', '', $body);

$jqNeedPos1 = stripos($body, '$(document');
$jqNeedPos2 = stripos($body, 'jQuery(');
$needsJquery = ($jqNeedPos1 !== false || $jqNeedPos2 !== false);
$jqNeedPos = false;
if ($jqNeedPos1 !== false && $jqNeedPos2 !== false) {
    $jqNeedPos = min($jqNeedPos1, $jqNeedPos2);
} elseif ($jqNeedPos1 !== false) {
    $jqNeedPos = $jqNeedPos1;
} elseif ($jqNeedPos2 !== false) {
    $jqNeedPos = $jqNeedPos2;
}

$jqScriptPos = stripos($body, 'jquery');

// Inject jQuery if the page references $/jQuery before any jQuery script include.
if ($needsJquery && ($jqScriptPos === false || ($jqNeedPos !== false && $jqNeedPos < $jqScriptPos))) {
    $jqueryTag = "<script src=\"https://code.jquery.com/jquery-3.7.1.min.js\" integrity=\"sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=\" crossorigin=\"anonymous\"></script>";
    $body = preg_replace('/<head\b[^>]*>/i', '$0' . $jqueryTag, $body, 1);
}

// Rewrite href/src/action to go through this proxy so URL updates and reload persists.
$body = preg_replace_callback(
    '/\b(href|src|action)=("|\')([^"\']+)("|\')/i',
    function ($m) use ($currentUrl, $builderBase, $allowedDomainSuffix, $token) {
        $attr = $m[1];
        $q1 = $m[2];
        $val = $m[3];
        $q2 = $m[4];

        if ($val === '' || $val[0] === '#') {
            return $m[0];
        }
        if (stripos($val, 'javascript:') === 0 || stripos($val, 'mailto:') === 0 || stripos($val, 'tel:') === 0) {
            return $m[0];
        }

        $abs = resolve_url($currentUrl, $val);

        // Do not proxy the homepage root and /login/ to avoid redirect loops
        if ($abs === $builderBase || $abs === $builderBase . '/' || $abs === $builderBase . '/login/' || $abs === $builderBase . '/login' || $abs === $builderBase . '/about/price/') {
            return $attr . '=' . $q1 . $abs . $q2;
        }

        $abs = normalize_builder_target($abs, $builderBase, $token);

        if (!host_allowed($abs, $allowedDomainSuffix)) {
            return $attr . '=' . $q1 . $abs . $q2;
        }

        return $attr . '=' . $q1 . proxy_url($abs) . $q2;
    },
    $body
);

// Also rewrite unquoted attributes (e.g. src=/assets/app.js)
$body = preg_replace_callback(
    '/\b(href|src|action)=([^"\'\s>]+)(?=[\s>])/i',
    function ($m) use ($currentUrl, $builderBase, $allowedDomainSuffix, $token) {
        $attr = $m[1];
        $val = $m[2];

        if ($val === '' || $val[0] === '#') {
            return $m[0];
        }
        if (stripos($val, 'javascript:') === 0 || stripos($val, 'mailto:') === 0 || stripos($val, 'tel:') === 0) {
            return $m[0];
        }

        $abs = resolve_url($currentUrl, $val);

        // Do not proxy the homepage root
        if ($abs === $builderBase || $abs === $builderBase . '/') {
            return $attr . '=' . $abs;
        }

        // Do not proxy the /login/ root
        if ($abs === $builderBase . '/login/' || $abs === $builderBase . '/login') {
            return $attr . '=' . $abs;
        }

        // Do not proxy the /_author/?tab=subscriptions/ root
        if ($abs === $builderBase . '/about/price/') {
            return $attr . '=' . $abs;
        }

        $abs = normalize_builder_target($abs, $builderBase, $token);

        if (!host_allowed($abs, $allowedDomainSuffix)) {
            return $attr . '=' . $abs;
        }

        return $attr . '=' . proxy_url($abs);
    },
    $body
);

$proxyShim = "<script>(function(){" .
    "var CURRENT_URL=" . json_encode($currentUrl) . ";" .
    "var PROXY_BASE=" . json_encode(proxy_self_base()) . ";" .
    "var ALLOWED_SUFFIX=" . json_encode($allowedDomainSuffix) . ";" .
    "var TOKEN=" . json_encode($token) . ";" .
    "var DEBUG=" . json_encode($debugMode) . ";" .
    "var LOG_BASE=" . json_encode(proxy_log_url_base()) . ";" .
    "function log(m){try{if(!DEBUG)return;(new Image()).src=LOG_BASE+encodeURIComponent(m);}catch(e){}}" .
    "function b64u(s){var b=btoa(unescape(encodeURIComponent(s)));return b.replace(/=+$/,'').replace(/\\+/g,'-').replace(/\\//g,'_');}" .
    "function abs(u){try{return (new URL(u, CURRENT_URL)).toString();}catch(e){return u;}}" .
    "function allowed(a){try{var h=(new URL(a)).hostname.toLowerCase();return h===ALLOWED_SUFFIX||h.endsWith('.'+ALLOWED_SUFFIX);}catch(e){return false;}}" .
    "function norm(a){if(a.indexOf('https://tcl.com/run-resume/index.php')===0){return 'https://tcl.com/run-resume/?nxtcur='+encodeURIComponent(TOKEN);} return a;}" .
    "function rewrite(u){if(!u||typeof u!=='string')return u; if(u.indexOf('data:')===0||u.indexOf('blob:')===0)return u; var a=norm(abs(u));" .
    "try{var uu=new URL(a); if(uu.pathname.indexOf('/realresume')===0 && uu.searchParams && uu.searchParams.get('u')){log('skip-already-proxied '+a); return u;}}catch(e){}" .
    " if(allowed(a)){var p=PROXY_BASE+encodeURIComponent(b64u(a)); log('rewrite '+u+' => '+p); return p;} log('no-rewrite '+u+' => '+a); return u;}" .
    "var of=window.fetch; if(of){window.fetch=function(input,init){try{if(typeof input==='string'){return of(rewrite(input),init);} if(input&&input.url){return of(new Request(rewrite(input.url), input), init);} }catch(e){} return of(input,init);};}" .
    "if(window.XMLHttpRequest){var oo=XMLHttpRequest.prototype.open;XMLHttpRequest.prototype.open=function(m,u){try{arguments[1]=rewrite(u);}catch(e){} return oo.apply(this, arguments);};}" .
    "try{var oa=window.location.assign; if(typeof oa==='function'){window.location.assign=function(u){try{return oa.call(window.location, rewrite(u));}catch(e){return oa.call(window.location, u);}};} }catch(e){}" .
    "try{var orp=window.location.replace; if(typeof orp==='function'){window.location.replace=function(u){try{return orp.call(window.location, rewrite(u));}catch(e){return orp.call(window.location, u);}};} }catch(e){}" .
    "try{var oopen=window.open; window.open=function(u,n,f){try{return oopen.call(window, rewrite(u), n, f);}catch(e){return oopen.call(window, u, n, f);}};}catch(e){}" .
    "try{var os=HTMLFormElement.prototype.submit; HTMLFormElement.prototype.submit=function(){try{if(this&&this.action){this.action=rewrite(this.action);} }catch(e){} return os.apply(this, arguments);};}catch(e){}" .
    "try{document.addEventListener('submit', function(ev){try{var f=ev.target; if(f&&f.action){f.action=rewrite(f.action);} }catch(e){}}, true);}catch(e){}" .
    "if(DEBUG){try{window.addEventListener('error',function(e){log('js_error '+(e.message||'')+' @'+(e.filename||'')+':'+(e.lineno||''));});window.addEventListener('unhandledrejection',function(e){log('promise_rejection '+String(e.reason));});}catch(e){}" .
    "try{document.addEventListener('submit',function(ev){try{var f=ev.target; if(f&&f.action){log('submit '+(f.method||'GET')+' '+f.action);}}catch(e){}},true);}catch(e){}" .
    "}" .
    "})();</script>";

if (stripos($body, '</head>') !== false) {
    $body = preg_replace('/<\/head>/i', $proxyShim . "</head>", $body, 1);
} else {
    $body = $proxyShim . $body;
}

echo $body;
?>
