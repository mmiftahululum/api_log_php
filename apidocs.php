<?php
/**
 * Halaman Interactive API Docs (Swagger UI / OpenAPI 3.0).
 * - Akses /apidocs.php         -> Tampilan interaktif Swagger UI
 * - Akses /apidocs.php?spec=1  -> Download / baca OpenAPI 3.0 JSON
 */

$config = require __DIR__ . '/config/config.php';
$tokenHeader = $config['app']['token_header'] ?? 'mifpro-token';

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
$baseUrl = $scheme . '://' . $host . $basePath;

$errorSchema = [
    'type' => 'object',
    'required' => ['status', 'message'],
    'properties' => [
        'status' => ['type' => 'boolean', 'example' => false],
        'message' => ['type' => 'string', 'example' => "Token {$tokenHeader} tidak valid"],
    ],
];

$errorResponse = function (string $description, string $exampleMessage) {
    return [
        'description' => $description,
        'content' => [
            'application/json' => [
                'schema' => ['$ref' => '#/components/schemas/ErrorResponse'],
                'example' => ['status' => false, 'message' => $exampleMessage],
            ],
        ],
    ];
};

$spec = [
    'openapi' => '3.0.3',
    'info' => [
        'title' => 'Private Log API',
        'version' => '1.0.0',
        'description' => "API pencatatan dan pencarian log request/response berbasis PHP & MySQL.\nSemua data log terisolasi per akun menggunakan header `{$tokenHeader}`.",
    ],
    'servers' => [
        ['url' => $baseUrl, 'description' => 'Server aktif saat ini'],
    ],
    'tags' => [
        ['name' => 'Logs', 'description' => 'Simpan, filter, dan autocomplete log API'],
        ['name' => 'Auth', 'description' => 'Autentikasi dashboard via Google Sign-In'],
    ],
    'components' => [
        'securitySchemes' => [
            'TokenAuth' => [
                'type' => 'apiKey',
                'in' => 'header',
                'name' => $tokenHeader,
                'description' => 'Token API unik milik akun (tersedia di header dashboard setelah login Google).',
            ],
        ],
        'schemas' => [
            'ErrorResponse' => $errorSchema,
            'LogItem' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'example' => '1'],
                    'api_url' => ['type' => 'string', 'example' => 'https://api.domain.com/v1/orders'],
                    'request_body' => ['type' => 'string', 'nullable' => true, 'example' => '{"order_id": 12345}'],
                    'response_body' => ['type' => 'string', 'nullable' => true, 'example' => '{"status": "success"}'],
                    'created_at' => ['type' => 'string', 'example' => '2026-10-13 10:15:30'],
                ],
            ],
            'PaginatedLogsResponse' => [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/LogItem']],
                    'page' => ['type' => 'integer', 'example' => 1],
                    'limit' => ['type' => 'integer', 'example' => 10],
                    'total' => ['type' => 'integer', 'example' => 1],
                    'total_page' => ['type' => 'integer', 'example' => 1],
                ],
            ],
        ],
    ],
    'paths' => [
        '/log.php' => [
            'post' => [
                'tags' => ['Logs'],
                'summary' => 'Simpan log API baru',
                'description' => 'Mencatat request dan response API yang terikat ke akun pemilik token.',
                'security' => [['TokenAuth' => []]],
                'requestBody' => [
                    'required' => true,
                    'content' => [
                        'application/x-www-form-urlencoded' => [
                            'schema' => [
                                'type' => 'object',
                                'required' => ['api_url'],
                                'properties' => [
                                    'api_url' => [
                                        'type' => 'string',
                                        'description' => 'Endpoint / URL API yang dipanggil',
                                        'example' => 'https://api.domain.com/v1/orders',
                                    ],
                                    'request' => [
                                        'type' => 'string',
                                        'description' => 'Payload request yang dikirim (string atau JSON string)',
                                        'example' => '{"order_id": 12345, "amount": 50000}',
                                    ],
                                    'response' => [
                                        'type' => 'string',
                                        'description' => 'Payload response yang diterima (string atau JSON string)',
                                        'example' => '{"status": "success", "code": 200}',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'responses' => [
                    '200' => [
                        'description' => 'Log berhasil disimpan',
                        'content' => [
                            'application/json' => [
                                'schema' => [
                                    'type' => 'object',
                                    'properties' => ['status' => ['type' => 'boolean', 'example' => true]],
                                ],
                            ],
                        ],
                    ],
                    '400' => $errorResponse('Parameter api_url kosong', 'Parameter api_url wajib diisi'),
                    '401' => $errorResponse('Token tidak ada atau tidak valid', "Token {$tokenHeader} tidak valid"),
                    '500' => $errorResponse('Koneksi database gagal', 'Database connection failed'),
                ],
            ],
        ],
        '/get_logs.php' => [
            'get' => [
                'tags' => ['Logs'],
                'summary' => 'Ambil daftar log berfilter',
                'description' => 'Mengambil daftar log akun dengan pagination, filter tanggal (Asia/Jakarta), filter URL, dan wildcard LIKE.',
                'security' => [['TokenAuth' => []]],
                'parameters' => [
                    ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 1, 'minimum' => 1], 'description' => 'Nomor halaman'],
                    ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 10, 'minimum' => 1], 'description' => 'Jumlah data per halaman'],
                    ['name' => 'start_date', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'date'], 'description' => 'Tanggal mulai (YYYY-MM-DD, Asia/Jakarta). Tanpa end_date, mencari seharian penuh.'],
                    ['name' => 'end_date', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'date'], 'description' => 'Tanggal selesai (YYYY-MM-DD, Asia/Jakarta)'],
                    ['name' => 'api', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Filter api_url (otomatis LIKE %api%)'],
                    ['name' => 'request', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Filter request_body dengan SQL LIKE manual (contoh: %12345%)'],
                    ['name' => 'response', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Filter response_body dengan SQL LIKE manual (contoh: %success%)'],
                    ['name' => 'search', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Pencarian umum di request_body / response_body'],
                ],
                'responses' => [
                    '200' => [
                        'description' => 'Daftar log berhasil diambil',
                        'content' => [
                            'application/json' => [
                                'schema' => ['$ref' => '#/components/schemas/PaginatedLogsResponse'],
                            ],
                        ],
                    ],
                    '401' => $errorResponse('Token tidak ada atau tidak valid', "Token {$tokenHeader} tidak valid"),
                    '500' => $errorResponse('Koneksi database gagal', 'Database connection failed'),
                ],
            ],
        ],
        '/get_api_list.php' => [
            'get' => [
                'tags' => ['Logs'],
                'summary' => 'Autocomplete daftar API URL',
                'description' => 'Mengembalikan maksimal 10 API URL unik milik akun yang cocok dengan kata kunci (case-insensitive).',
                'security' => [['TokenAuth' => []]],
                'parameters' => [
                    ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Kata kunci URL API'],
                ],
                'responses' => [
                    '200' => [
                        'description' => 'Daftar API URL',
                        'content' => [
                            'application/json' => [
                                'schema' => ['type' => 'array', 'items' => ['type' => 'string']],
                                'example' => [
                                    'https://api.domain.com/v1/orders',
                                    'https://api.domain.com/v1/orders/detail',
                                ],
                            ],
                        ],
                    ],
                    '401' => $errorResponse('Token tidak ada atau tidak valid', "Token {$tokenHeader} tidak valid"),
                    '500' => $errorResponse('Koneksi database gagal', 'Database connection failed'),
                ],
            ],
        ],
        '/auth_google.php' => [
            'post' => [
                'tags' => ['Auth'],
                'summary' => 'Login dashboard dengan Google ID Token',
                'description' => 'Memverifikasi JWT credential dari Google Identity Services, membuat/memperbarui akun, lalu membuat session PHP.',
                'requestBody' => [
                    'required' => true,
                    'content' => [
                        'application/x-www-form-urlencoded' => [
                            'schema' => [
                                'type' => 'object',
                                'required' => ['credential'],
                                'properties' => [
                                    'credential' => ['type' => 'string', 'description' => 'ID token JWT dari Google Identity Services'],
                                ],
                            ],
                        ],
                    ],
                ],
                'responses' => [
                    '200' => [
                        'description' => 'Login berhasil',
                        'content' => [
                            'application/json' => [
                                'schema' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'status' => ['type' => 'boolean', 'example' => true],
                                        'redirect' => ['type' => 'string', 'example' => 'index.php'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    '400' => $errorResponse('Credential tidak ditemukan / data tidak lengkap', 'Credential Google tidak ditemukan'),
                    '401' => $errorResponse('Token Google tidak valid / Client ID tidak cocok', 'Token Google tidak valid'),
                    '405' => $errorResponse('Method selain POST', 'Method tidak diizinkan'),
                    '500' => $errorResponse('Gagal membuat akun / koneksi database', 'Database connection failed'),
                ],
            ],
        ],
    ],
];

if (isset($_GET['spec'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>API Docs (OpenAPI / Swagger) - API Logs</title>
    <link rel="icon" type="image/x-icon" href="https://log.mifpro.com/log.ico">
    <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5/swagger-ui.css">
    <style>
        body {
            margin: 0;
            background: #f8fafc;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif;
        }

        .topbar-nav {
            background: #2c3e50;
            color: #fff;
            padding: 12px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }

        .topbar-nav h1 {
            margin: 0;
            font-size: 17px;
        }

        .topbar-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .topbar-actions a {
            color: #fff;
            text-decoration: none;
            background: #3498db;
            padding: 6px 12px;
            border-radius: 5px;
            font-size: 13px;
        }

        .topbar-actions a.secondary {
            background: #34495e;
        }

        .topbar-actions a:hover {
            opacity: 0.9;
        }

        #swagger-ui {
            max-width: 1200px;
            margin: 0 auto;
            padding-bottom: 40px;
        }
    </style>
</head>

<body>
    <div class="topbar-nav">
        <h1>📘 Interactive API Docs (OpenAPI 3.0)</h1>
        <div class="topbar-actions">
            <a href="apidocs.php?spec=1" class="secondary" target="_blank">OpenAPI JSON</a>
            <a href="docs.php" class="secondary">Panduan Ringkas</a>
            <a href="index.php">← Dashboard</a>
        </div>
    </div>

    <div id="swagger-ui"></div>

    <script src="https://unpkg.com/swagger-ui-dist@5/swagger-ui-bundle.js"></script>
    <script>
        window.onload = function () {
            SwaggerUIBundle({
                spec: <?= json_encode($spec, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>,
                dom_id: '#swagger-ui',
                deepLinking: true,
                presets: [SwaggerUIBundle.presets.apis],
                layout: 'BaseLayout',
                persistAuthorization: true
            });
        };
    </script>
</body>

</html>
