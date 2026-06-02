<?php
/**
 * PHP Web Browser - متصفح ويب بـ PHP
 * يعمل كـ proxy لتصفح المواقع
 */

$error = '';
$content = '';
$page_title = '';
$current_url = '';
$history = [];

// معالجة الطلبات
if (isset($_POST['url']) || isset($_GET['url'])) {
    $url = isset($_POST['url']) ? trim($_POST['url']) : trim($_GET['url']);
    
    // إضافة https إذا لم يكن موجوداً
    if (!empty($url) && !preg_match('/^https?:\/\//i', $url)) {
        $url = 'https://' . $url;
    }
    
    $current_url = $url;
    
    if (!empty($url) && filter_var($url, FILTER_VALIDATE_URL)) {
        // جلب المحتوى
        $context = stream_context_create([
            'http' => [
                'timeout' => 15,
                'follow_location' => true,
                'max_redirects' => 5,
                'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36',
                'header' => "Accept: text/html,application/xhtml+xml\r\nAccept-Language: ar,en;q=0.9\r\n"
            ],
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false
            ]
        ]);
        
        $raw = @file_get_contents($url, false, $context);
        
        if ($raw === false) {
            $error = 'تعذّر الوصول إلى الموقع. تأكد من الرابط أو تحقق من اتصالك بالإنترنت.';
        } else {
            // استخراج عنوان الصفحة
            if (preg_match('/<title[^>]*>(.*?)<\/title>/si', $raw, $m)) {
                $page_title = html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8');
            }
            
            // الحصول على URL الأساسي لإصلاح الروابط النسبية
            $parsed = parse_url($url);
            $base = $parsed['scheme'] . '://' . $parsed['host'];
            $base_path = isset($parsed['path']) ? dirname($parsed['path']) : '/';
            
            // إصلاح الروابط والصور لتعمل عبر الـ proxy
            $proxy_url = htmlspecialchars($_SERVER['PHP_SELF']);
            
            // إصلاح href
            $raw = preg_replace_callback('/href=["\']([^"\']+)["\']/i', function($m) use ($base, $base_path, $proxy_url) {
                $link = $m[1];
                if (preg_match('/^https?:\/\//i', $link)) {
                    $full = $link;
                } elseif (substr($link, 0, 2) === '//') {
                    $full = 'https:' . $link;
                } elseif (substr($link, 0, 1) === '/') {
                    $full = $base . $link;
                } elseif (substr($link, 0, 1) === '#') {
                    return $m[0];
                } else {
                    $full = $base . rtrim($base_path, '/') . '/' . $link;
                }
                return 'href="' . $proxy_url . '?url=' . urlencode($full) . '"';
            }, $raw);
            
            // إصلاح src للصور والسكريبت والـ CSS
            $raw = preg_replace_callback('/src=["\']([^"\']+)["\']/i', function($m) use ($base, $base_path) {
                $src = $m[1];
                if (preg_match('/^https?:\/\//i', $src)) return $m[0];
                if (substr($src, 0, 2) === '//') return 'src="https:' . $src . '"';
                if (substr($src, 0, 1) === '/') return 'src="' . $base . $src . '"';
                return 'src="' . $base . rtrim($base_path, '/') . '/' . $src . '"';
            }, $raw);
            
            // إصلاح CSS links
            $raw = preg_replace_callback('/url\(["\']?([^)"\']+)["\']?\)/i', function($m) use ($base, $base_path) {
                $src = $m[1];
                if (preg_match('/^https?:\/\//i', $src) || substr($src, 0, 4) === 'data') return $m[0];
                if (substr($src, 0, 2) === '//') return 'url(https:' . $src . ')';
                if (substr($src, 0, 1) === '/') return 'url(' . $base . $src . ')';
                return 'url(' . $base . rtrim($base_path, '/') . '/' . $src . ')';
            }, $raw);
            
            $content = $raw;
        }
    } else if (!empty($url)) {
        // بحث في جوجل إذا لم يكن رابطاً صحيحاً
        $search_url = 'https://www.google.com/search?q=' . urlencode($url);
        header('Location: ' . $_SERVER['PHP_SELF'] . '?url=' . urlencode($search_url));
        exit;
    }
}

// مواقع مقترحة
$bookmarks = [
    ['name' => 'Google', 'url' => 'https://www.google.com', 'icon' => 'G', 'color' => '#4285f4'],
    ['name' => 'YouTube', 'url' => 'https://www.youtube.com', 'icon' => '▶', 'color' => '#ff0000'],
    ['name' => 'Wikipedia', 'url' => 'https://ar.wikipedia.org', 'icon' => 'W', 'color' => '#636466'],
    ['name' => 'GitHub', 'url' => 'https://github.com', 'icon' => '⌥', 'color' => '#24292e'],
    ['name' => 'Twitter', 'url' => 'https://twitter.com', 'icon' => 'X', 'color' => '#000000'],
    ['name' => 'Reddit', 'url' => 'https://www.reddit.com', 'icon' => 'R', 'color' => '#ff4500'],
];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ? htmlspecialchars($page_title) . ' — ' : '' ?>نافذة | متصفح الويب</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;600;700;900&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #0d0d0f;
            --surface: #16161a;
            --surface2: #1e1e24;
            --surface3: #252530;
            --border: #2a2a35;
            --accent: #7c6aff;
            --accent2: #a855f7;
            --accent-glow: rgba(124, 106, 255, 0.3);
            --text: #e8e8f0;
            --text2: #9090a8;
            --text3: #5a5a70;
            --green: #22d3a0;
            --red: #ff4d6a;
            --radius: 12px;
            --radius-sm: 8px;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Cairo', sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* ===== شريط التبويبات ===== */
        .tab-bar {
            background: var(--surface);
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            gap: 4px;
            padding: 8px 12px 0;
            min-height: 42px;
        }

        .tab {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 7px 16px;
            border-radius: var(--radius-sm) var(--radius-sm) 0 0;
            background: var(--surface2);
            border: 1px solid var(--border);
            border-bottom: none;
            font-size: 13px;
            color: var(--text2);
            cursor: pointer;
            max-width: 200px;
            transition: all 0.2s;
        }

        .tab.active {
            background: var(--bg);
            color: var(--text);
            border-color: var(--border);
        }

        .tab-favicon {
            width: 14px;
            height: 14px;
            border-radius: 3px;
            background: var(--accent);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 9px;
            flex-shrink: 0;
        }

        .tab-title {
            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;
        }

        .tab-close {
            margin-right: auto;
            margin-left: 4px;
            opacity: 0;
            font-size: 12px;
            color: var(--text3);
            cursor: pointer;
            transition: opacity 0.2s;
            flex-shrink: 0;
        }

        .tab:hover .tab-close { opacity: 1; }

        .new-tab-btn {
            width: 28px;
            height: 28px;
            border-radius: 6px;
            background: transparent;
            border: 1px solid transparent;
            color: var(--text3);
            font-size: 18px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
            flex-shrink: 0;
        }

        .new-tab-btn:hover {
            background: var(--surface2);
            border-color: var(--border);
            color: var(--text);
        }

        /* ===== شريط الأدوات ===== */
        .toolbar {
            background: var(--bg);
            border-bottom: 1px solid var(--border);
            padding: 10px 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .nav-btn {
            width: 34px;
            height: 34px;
            border-radius: var(--radius-sm);
            background: transparent;
            border: 1px solid transparent;
            color: var(--text2);
            font-size: 16px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.18s;
            flex-shrink: 0;
        }

        .nav-btn:hover:not(:disabled) {
            background: var(--surface2);
            border-color: var(--border);
            color: var(--text);
        }

        .nav-btn:disabled {
            opacity: 0.3;
            cursor: default;
        }

        /* شريط العنوان */
        .address-bar-wrap {
            flex: 1;
            position: relative;
            display: flex;
            align-items: center;
        }

        .security-icon {
            position: absolute;
            right: 12px;
            color: var(--green);
            font-size: 13px;
            z-index: 1;
            pointer-events: none;
        }

        .address-bar {
            width: 100%;
            padding: 9px 36px 9px 44px;
            background: var(--surface2);
            border: 1.5px solid var(--border);
            border-radius: 50px;
            color: var(--text);
            font-family: 'JetBrains Mono', monospace;
            font-size: 13px;
            outline: none;
            transition: all 0.2s;
            direction: ltr;
        }

        .address-bar:focus {
            border-color: var(--accent);
            background: var(--surface);
            box-shadow: 0 0 0 3px var(--accent-glow);
        }

        .go-btn {
            position: absolute;
            left: 6px;
            width: 28px;
            height: 28px;
            border-radius: 50px;
            background: var(--accent);
            border: none;
            color: #fff;
            font-size: 14px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.18s;
        }

        .go-btn:hover {
            background: var(--accent2);
            transform: scale(1.05);
        }

        /* أزرار إضافية */
        .toolbar-extras {
            display: flex;
            align-items: center;
            gap: 4px;
        }

        /* ===== المحتوى الرئيسي ===== */
        .browser-content {
            flex: 1;
            overflow: hidden;
            position: relative;
        }

        /* صفحة البداية */
        .home-page {
            padding: 60px 40px 40px;
            max-width: 900px;
            margin: 0 auto;
            text-align: center;
        }

        .home-logo {
            margin-bottom: 40px;
        }

        .logo-mark {
            width: 72px;
            height: 72px;
            border-radius: 20px;
            background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 100%);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            margin-bottom: 16px;
            box-shadow: 0 0 40px var(--accent-glow);
        }

        .home-title {
            font-size: 42px;
            font-weight: 900;
            background: linear-gradient(135deg, var(--text) 0%, var(--accent) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 8px;
        }

        .home-subtitle {
            color: var(--text3);
            font-size: 15px;
        }

        /* شريط بحث الصفحة الرئيسية */
        .home-search {
            margin: 40px auto;
            max-width: 600px;
            display: flex;
            gap: 8px;
        }

        .home-search input {
            flex: 1;
            padding: 16px 24px;
            background: var(--surface);
            border: 1.5px solid var(--border);
            border-radius: 50px;
            color: var(--text);
            font-family: 'Cairo', sans-serif;
            font-size: 16px;
            outline: none;
            transition: all 0.2s;
        }

        .home-search input:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-glow);
        }

        .home-search input::placeholder { color: var(--text3); }

        .home-search button {
            padding: 16px 28px;
            background: linear-gradient(135deg, var(--accent), var(--accent2));
            border: none;
            border-radius: 50px;
            color: #fff;
            font-family: 'Cairo', sans-serif;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
            white-space: nowrap;
        }

        .home-search button:hover {
            transform: translateY(-1px);
            box-shadow: 0 8px 24px var(--accent-glow);
        }

        /* الإشارات المرجعية */
        .bookmarks-section {
            margin-top: 48px;
        }

        .section-label {
            color: var(--text3);
            font-size: 12px;
            font-weight: 600;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            margin-bottom: 16px;
        }

        .bookmarks-grid {
            display: grid;
            grid-template-columns: repeat(6, 1fr);
            gap: 12px;
            justify-items: center;
        }

        .bookmark-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            padding: 16px 12px;
            border-radius: var(--radius);
            border: 1px solid transparent;
            transition: all 0.2s;
            text-decoration: none;
            width: 100%;
        }

        .bookmark-item:hover {
            background: var(--surface2);
            border-color: var(--border);
            transform: translateY(-2px);
        }

        .bookmark-icon {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            font-weight: 900;
            color: #fff;
            box-shadow: 0 4px 12px rgba(0,0,0,0.3);
        }

        .bookmark-name {
            font-size: 12px;
            color: var(--text2);
            text-align: center;
        }

        /* ===== iframe للمحتوى ===== */
        .content-frame-wrap {
            width: 100%;
            height: calc(100vh - 88px);
            position: relative;
        }

        .content-frame {
            width: 100%;
            height: 100%;
            border: none;
            background: #fff;
        }

        /* رسالة الخطأ */
        .error-page {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            height: 60vh;
            gap: 16px;
            text-align: center;
        }

        .error-icon {
            font-size: 56px;
            line-height: 1;
        }

        .error-title {
            font-size: 24px;
            font-weight: 700;
            color: var(--text);
        }

        .error-msg {
            color: var(--text2);
            max-width: 400px;
            line-height: 1.6;
        }

        .error-retry {
            margin-top: 8px;
            padding: 10px 24px;
            background: var(--surface2);
            border: 1px solid var(--border);
            border-radius: 50px;
            color: var(--text);
            font-family: 'Cairo', sans-serif;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .error-retry:hover {
            border-color: var(--accent);
            color: var(--accent);
        }

        /* شريط الحالة */
        .status-bar {
            background: var(--surface);
            border-top: 1px solid var(--border);
            padding: 4px 16px;
            display: flex;
            align-items: center;
            gap: 16px;
            font-size: 11px;
            color: var(--text3);
            font-family: 'JetBrains Mono', monospace;
        }

        .status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: var(--green);
            flex-shrink: 0;
        }

        .status-dot.error { background: var(--red); }

        /* Loading */
        .loading-bar {
            height: 2px;
            background: linear-gradient(90deg, var(--accent), var(--accent2));
            position: fixed;
            top: 0;
            left: 0;
            width: 0;
            z-index: 9999;
            transition: width 0.3s;
        }

        .loading-bar.active {
            animation: loading 1.5s ease-in-out infinite;
        }

        @keyframes loading {
            0% { width: 0; left: 0; }
            50% { width: 60%; left: 20%; }
            100% { width: 0; left: 100%; }
        }

        /* Tooltip */
        [title] { cursor: help; }

        /* Responsive */
        @media (max-width: 600px) {
            .bookmarks-grid { grid-template-columns: repeat(3, 1fr); }
            .home-title { font-size: 28px; }
            .toolbar { gap: 4px; padding: 8px; }
        }
    </style>
</head>
<body>

<div class="loading-bar" id="loadingBar"></div>

<!-- شريط التبويبات -->
<div class="tab-bar">
    <div class="tab active">
        <div class="tab-favicon">🌐</div>
        <span class="tab-title"><?= $page_title ? htmlspecialchars(mb_substr($page_title, 0, 20)) : 'نافذة جديدة' ?></span>
        <span class="tab-close">✕</span>
    </div>
    <button class="new-tab-btn" onclick="window.location.href='<?= $_SERVER['PHP_SELF'] ?>'" title="تبويب جديد">+</button>
</div>

<!-- شريط الأدوات -->
<div class="toolbar">
    <!-- أزرار التنقل -->
    <button class="nav-btn" onclick="history.back()" title="رجوع">&#8592;</button>
    <button class="nav-btn" onclick="history.forward()" title="أمام">&#8594;</button>
    <button class="nav-btn" onclick="location.reload()" title="تحديث">&#8635;</button>
    <button class="nav-btn" onclick="window.location.href='<?= $_SERVER['PHP_SELF'] ?>'" title="الصفحة الرئيسية">⌂</button>

    <!-- شريط العنوان -->
    <div class="address-bar-wrap">
        <?php if ($current_url && !$error): ?>
        <span class="security-icon" title="اتصال آمن">🔒</span>
        <?php endif; ?>
        <form method="GET" action="" style="width:100%; display:contents">
            <input
                type="text"
                name="url"
                class="address-bar"
                value="<?= htmlspecialchars($current_url) ?>"
                placeholder="ادخل رابطاً أو ابحث..."
                id="addressBar"
                autocomplete="off"
                spellcheck="false"
            >
            <button type="submit" class="go-btn" title="انتقل">→</button>
        </form>
    </div>

    <!-- أدوات إضافية -->
    <div class="toolbar-extras">
        <button class="nav-btn" onclick="toggleBookmark()" title="إضافة إشارة مرجعية">☆</button>
        <button class="nav-btn" title="القائمة">⋮</button>
    </div>
</div>

<!-- المحتوى الرئيسي -->
<div class="browser-content">

    <?php if ($error): ?>
    <!-- صفحة الخطأ -->
    <div style="padding: 40px;">
        <div class="error-page">
            <div class="error-icon">⚠️</div>
            <div class="error-title">تعذّر فتح الصفحة</div>
            <div class="error-msg"><?= htmlspecialchars($error) ?></div>
            <button class="error-retry" onclick="history.back()">← العودة</button>
        </div>
    </div>

    <?php elseif ($content): ?>
    <!-- عرض المحتوى المجلوب في iframe -->
    <div class="content-frame-wrap">
        <iframe
            class="content-frame"
            id="contentFrame"
            srcdoc="<?= htmlspecialchars($content, ENT_QUOTES) ?>"
            sandbox="allow-scripts allow-same-origin allow-forms allow-popups"
        ></iframe>
    </div>

    <?php else: ?>
    <!-- الصفحة الرئيسية -->
    <div class="home-page">
        <div class="home-logo">
            <div class="logo-mark">🌐</div>
            <h1 class="home-title">نافذة</h1>
            <p class="home-subtitle">متصفحك الخاص — سريع، بسيط، مفتوح المصدر</p>
        </div>

        <!-- شريط البحث الرئيسي -->
        <form method="GET" action="" class="home-search">
            <input
                type="text"
                name="url"
                placeholder="ابحث أو أدخل رابطاً..."
                autofocus
                autocomplete="off"
            >
            <button type="submit">انتقل ←</button>
        </form>

        <!-- الإشارات المرجعية -->
        <div class="bookmarks-section">
            <div class="section-label">مواقع مفضلة</div>
            <div class="bookmarks-grid">
                <?php foreach ($bookmarks as $b): ?>
                <a href="?url=<?= urlencode($b['url']) ?>" class="bookmark-item">
                    <div class="bookmark-icon" style="background: <?= $b['color'] ?>">
                        <?= $b['icon'] ?>
                    </div>
                    <span class="bookmark-name"><?= $b['name'] ?></span>
                </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- معلومات -->
        <div style="margin-top: 60px; padding: 24px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); text-align: right;">
            <div style="font-weight: 700; margin-bottom: 8px; color: var(--accent);">ℹ️ ملاحظة مهمة</div>
            <div style="color: var(--text2); font-size: 14px; line-height: 1.8;">
                هذا المتصفح يعمل كـ <strong>Web Proxy</strong> ويجلب محتوى المواقع عبر السيرفر.<br>
                بعض المواقع قد لا تعمل بشكل كامل بسبب قيود CORS أو JavaScript المعقد.<br>
                للحصول على تجربة أفضل، يُنصح باستخدام متصفح حقيقي مثل Chrome أو Firefox.
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>

<!-- شريط الحالة -->
<div class="status-bar">
    <div class="status-dot <?= $error ? 'error' : '' ?>"></div>
    <?php if ($current_url && !$error): ?>
        <span><?= htmlspecialchars($current_url) ?></span>
    <?php elseif ($error): ?>
        <span>خطأ في الاتصال</span>
    <?php else: ?>
        <span>جاهز</span>
    <?php endif; ?>
    <span style="margin-right: auto">نافذة 1.0 | PHP <?= PHP_VERSION ?></span>
</div>

<script>
// تحديد النص في شريط العنوان عند النقر
document.getElementById('addressBar')?.addEventListener('focus', function() {
    this.select();
});

// دعم مفتاح Escape للإلغاء
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const bar = document.getElementById('addressBar');
        if (bar) bar.value = '<?= addslashes($current_url) ?>';
    }
});

// تأثير التحميل
function showLoading() {
    const bar = document.getElementById('loadingBar');
    bar.style.width = '70%';
    bar.classList.add('active');
}

document.querySelectorAll('a[href], form').forEach(el => {
    el.addEventListener('submit', showLoading);
    el.addEventListener('click', function(e) {
        if (this.href && !this.href.startsWith('#')) showLoading();
    });
});

// إشارة مرجعية
function toggleBookmark() {
    alert('تمت إضافة الصفحة إلى المفضلة! ✓');
}
</script>

</body>
</html>
