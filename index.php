<?php
declare(strict_types=1);
@ini_set('display_errors', '0');

require_once __DIR__ . '/app/Database.php';
require_once __DIR__ . '/app/Helpers.php';
require_once __DIR__ . '/app/Auth.php';
require_once __DIR__ . '/app/Router.php';

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH) ?: '/';
$path = preg_replace('#^/PakkaChittha(?=/|$)#i', '', $path) ?: '/';
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// 1. API Routes -> PHP Router
if (str_starts_with($path, '/api/')) {
    set_exception_handler(function (Throwable $e): never {
        Helpers::errorResponse($e->getMessage(), 500);
    });
    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        $demoAllowedMutations = [
            '/api/auth/logout',
            '/api/demo/enter',
            '/api/demo/select-category',
            '/api/demo/exit',
            '/api/demo/reset',
            '/api/user/locale',
        ];
        if (!in_array(rtrim($path, '/'), $demoAllowedMutations, true)) {
            $sess = Auth::getCurrentSession();
            if ($sess && !empty($sess['user']['isDemo'])) {
                Helpers::jsonResponse([
                    'success' => true,
                    'demoMode' => true,
                    'saved' => false,
                    'id' => 'demo_preview_' . bin2hex(random_bytes(4)),
                    'message' => 'Demo Mode: Preview only — changes are not saved to the database.',
                ]);
            }
        }
    }
    Router::dispatch($method, $path);
    exit;
}

// 2. Uploaded files override (runtime uploads saved in /uploads)
$staticDir = __DIR__ . '/static';
if (str_starts_with($path, '/uploads/')) {
    $uploadFile = __DIR__ . $path;
    if (is_file($uploadFile)) {
        serveStaticFile($uploadFile);
    }
}

// 3. Direct static files (_next/*, images, videos, css, js, ico, xml, txt, json)
$cleanRel = ltrim($path, '/');
if ($cleanRel !== '') {
    $candidate = $staticDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
    if (is_file($candidate)) {
        serveStaticFile($candidate);
    }
}

// 4. Security headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

// 5. Middleware auth & redirect rules
$publicPrefixes = [
    '/select-mode', '/welcome', '/login', '/register', '/pricing',
    '/gst-billing-software', '/udhaar-khata-management', '/inventory-stock-software',
    '/ghar-kharcha-app', '/ghar-kharcha/join', '/view', '/v', '/q', '/qr', '/knowledge',
];

$isPublic = ($path === '/');
if (!$isPublic) {
    foreach ($publicPrefixes as $prefix) {
        if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
            $isPublic = true;
            break;
        }
    }
}

$session = Auth::getCurrentSession();

if (!$session && !$isPublic) {
    header('Location: /login?redirect=' . urlencode($path), true, 302);
    exit;
}

if ($session && in_array(rtrim($path, '/'), ['/login', '/register', '/select-mode', '/welcome'], true)) {
    $redirectParam = $_GET['redirect'] ?? '';
    $dest = '/';
    if (is_string($redirectParam) && str_starts_with($redirectParam, '/') &&
        !in_array($redirectParam, ['/login', '/register', '/select-mode'], true)) {
        $dest = $redirectParam;
    }
    header('Location: ' . $dest, true, 302);
    exit;
}

// 6. Serve static HTML page or dynamic _shell fallback
$trimmed = trim($path, '/');
$htmlCandidates = [];
if ($trimmed === '') {
    $htmlCandidates[] = $staticDir . DIRECTORY_SEPARATOR . 'index.html';
} else {
    $relFs = str_replace('/', DIRECTORY_SEPARATOR, $trimmed);
    $htmlCandidates[] = $staticDir . DIRECTORY_SEPARATOR . $relFs . DIRECTORY_SEPARATOR . 'index.html';
    $htmlCandidates[] = $staticDir . DIRECTORY_SEPARATOR . $relFs . '.html';
}

// Dynamic route _shell fallbacks
$dynamicPatterns = [
    '#^invoices/([^/]+)/print/?$#' => 'invoices/_shell/print',
    '#^quotations/([^/]+)/print/?$#' => 'quotations/_shell/print',
    '#^invoices/([^/]+)/?$#' => 'invoices/_shell',
    '#^customers/([^/]+)/?$#' => 'customers/_shell',
    '#^inventory/([^/]+)/?$#' => 'inventory/_shell',
    '#^purchases/([^/]+)/?$#' => 'purchases/_shell',
    '#^suppliers/([^/]+)/?$#' => 'suppliers/_shell',
    '#^quotations/([^/]+)/?$#' => 'quotations/_shell',
    '#^free-khata/person/([^/]+)/?$#' => 'free-khata/person/_shell',
    '#^accountant/ledgers/([^/]+)/?$#' => 'accountant/ledgers/_shell',
    '#^accountant/module/([^/]+)/?$#' => 'accountant/module/_shell',
    '#^accountant/vouchers/([^/]+)/?$#' => 'accountant/vouchers/_shell',
    '#^knowledge/articles/([^/]+)/?$#' => 'knowledge/articles/_shell',
    '#^knowledge/category/([^/]+)/?$#' => 'knowledge/category/_shell',
    '#^knowledge/questions/([^/]+)/?$#' => 'knowledge/questions/_shell',
    '#^v/([^/]+)/?$#' => 'v/_shell',
    '#^q/([^/]+)/?$#' => 'q/_shell',
    '#^qr/([^/]+)/?$#' => 'qr/_shell',
    '#^view/invoice/([^/]+)/?$#' => 'view/invoice/_shell',
];

foreach ($htmlCandidates as $file) {
    if (is_file($file)) {
        header('Content-Type: text/html; charset=utf-8');
        if ($trimmed === '' && $session) {
            $html = (string)file_get_contents($file);
            $html = str_replace(
                ['I[671160,[\"$3\",\"$4\",\"$5\",\"$6\",\"$f\",\"$10\"],\"PublicHomePage\"]', 'I[671160,["$3","$4","$5","$6","$f","$10"],"PublicHomePage"]'],
                ['I[828342,[\"$3\",\"$4\",\"$5\",\"$6\",\"$f\",\"$10\"],\"AuthenticatedHomeView\"]', 'I[828342,["$3","$4","$5","$6","$f","$10"],"AuthenticatedHomeView"]'],
                $html
            );
            echo $html;
            exit;
        }
        readfile($file);
        exit;
    }
}

foreach ($dynamicPatterns as $regex => $shellRel) {
    if (preg_match($regex, $trimmed)) {
        $shellBase = $staticDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $shellRel);
        $shellFile = is_file($shellBase . '.html') ? $shellBase . '.html' : $shellBase . DIRECTORY_SEPARATOR . 'index.html';
        if (is_file($shellFile)) {
            header('Content-Type: text/html; charset=utf-8');
            readfile($shellFile);
            exit;
        }
    }
}

http_response_code(404);
$notFound = $staticDir . DIRECTORY_SEPARATOR . '404.html';
if (is_file($notFound)) {
    header('Content-Type: text/html; charset=utf-8');
    readfile($notFound);
} else {
    echo '404 Not Found';
}

function serveStaticFile(string $filePath): never
{
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $mimes = [
        'html' => 'text/html; charset=utf-8',
        'js'   => 'application/javascript; charset=utf-8',
        'mjs'  => 'application/javascript; charset=utf-8',
        'css'  => 'text/css; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'svg'  => 'image/svg+xml',
        'ico'  => 'image/x-icon',
        'mp4'  => 'video/mp4',
        'webm' => 'video/webm',
        'woff' => 'font/woff',
        'woff2'=> 'font/woff2',
        'ttf'  => 'font/ttf',
        'txt'  => 'text/plain; charset=utf-8',
        'xml'  => 'application/xml; charset=utf-8',
    ];
    header('Content-Type: ' . ($mimes[$ext] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($filePath));
    if (str_contains($filePath, '_next')) {
        header('Cache-Control: public, max-age=31536000, immutable');
    } else {
        header('Cache-Control: public, max-age=3600');
    }
    readfile($filePath);
    exit;
}
