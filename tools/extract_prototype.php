<?php

/**
 * Phase 1 extractor: split the original HTML prototype into Laravel Blade + assets.
 * Does NOT modify the original reference file.
 */

$root = dirname(__DIR__);
$src = $root . '/icy_popps_erp_complete_16_module_enterprise_integrated_prototype.html';

if (! is_file($src)) {
    fwrite(STDERR, "Reference HTML not found: {$src}\n");
    exit(1);
}

$html = file_get_contents($src);

// --- CSS ---
if (! preg_match('/<style>(.*?)<\/style>/s', $html, $m)) {
    fwrite(STDERR, "Could not extract <style>\n");
    exit(1);
}
$css = trim($m[1]) . "\n";
file_put_contents($root . '/public/assets/css/app.css', $css);
echo "Wrote public/assets/css/app.css (" . strlen($css) . " bytes)\n";

// --- JS (last script block without src) ---
if (! preg_match_all('/<script(?![^>]*\bsrc=)[^>]*>(.*?)<\/script>/s', $html, $scripts, PREG_SET_ORDER)) {
    fwrite(STDERR, "Could not extract inline <script>\n");
    exit(1);
}
$js = trim(end($scripts)[1]);

// Laravel routing bridge: keep SPA switchModule, sync URL + honor window.ERP_INITIAL_MODULE
$bridge = <<<'JS'


    /* =========================================================================
       LARAVEL PHASE-1 ROUTING BRIDGE (prototype UI preserved)
       ========================================================================= */
    const ERP_ROUTE_MAP = {
      mod1: '/modules/admin-business',
      mod2: '/modules/supplier-purchase',
      mod3: '/modules/grn-liquid-stock',
      mod4: '/modules/freezer-freezing',
      mod5: '/modules/frozen-warehouse',
      mod6: '/modules/cart-field-sales',
      mod7: '/modules/counter-pos',
      mod8: '/modules/franchise-partners',
      mod9: '/modules/accounts',
      mod10: '/modules/expense-cost',
      mod11: '/modules/hr-employees',
      mod12: '/modules/recruitment-leads',
      mod13: '/modules/salary-incentives',
      mod14: '/modules/sales-targets-kpi',
      mod15: '/modules/reports-bi',
      mod16: '/modules/audit-security'
    };

    const ERP_ROUTE_TO_MODULE = Object.fromEntries(
      Object.entries(ERP_ROUTE_MAP).map(([k, v]) => [v, k])
    );

    const __switchModuleOriginal = switchModule;
    switchModule = function (modKey, options = {}) {
      __switchModuleOriginal(modKey);
      if (options.skipHistory) return;
      const path = ERP_ROUTE_MAP[modKey];
      if (path && window.location.pathname !== path) {
        window.history.pushState({ module: modKey }, '', path);
      }
    };

    window.addEventListener('popstate', (event) => {
      const mod = (event.state && event.state.module)
        || ERP_ROUTE_TO_MODULE[window.location.pathname]
        || (window.ERP_INITIAL_MODULE || 'mod1');
      switchModule(mod, { skipHistory: true });
    });

JS;

// Patch window.onload to honor ERP_INITIAL_MODULE
$js = preg_replace(
    '/window\.onload\s*=\s*function\s*\(\s*\)\s*\{/',
    $bridge . "\n    window.onload = function () {\n      const bootModule = window.ERP_INITIAL_MODULE || 'mod1';\n      if (bootModule && bootModule !== 'mod1') {\n        switchModule(bootModule, { skipHistory: true });\n      } else {\n",
    $js,
    1,
    $count
);

if ($count !== 1) {
    fwrite(STDERR, "Failed to patch window.onload\n");
    exit(1);
}

// Close the else branch before closing of onload
$js = preg_replace(
    '/window\.onload = function \(\) \{\n      const bootModule = window\.ERP_INITIAL_MODULE \|\| \'mod1\';\n      if \(bootModule && bootModule !== \'mod1\'\) \{\n        switchModule\(bootModule, \{ skipHistory: true \}\);\n      \} else \{\n\s*refreshAll\(\);\n\s*\};/',
    "window.onload = function () {\n      const bootModule = window.ERP_INITIAL_MODULE || 'mod1';\n      if (bootModule && bootModule !== 'mod1') {\n        switchModule(bootModule, { skipHistory: true });\n      } else {\n        refreshAll();\n      }\n    };",
    $js,
    1,
    $count2
);

if ($count2 !== 1) {
    // Fallback: append closing brace manually if regex failed due to whitespace
    $js = str_replace(
        "window.onload = function () {\n      const bootModule = window.ERP_INITIAL_MODULE || 'mod1';\n      if (bootModule && bootModule !== 'mod1') {\n        switchModule(bootModule, { skipHistory: true });\n      } else {\n      refreshAll();\n    };",
        "window.onload = function () {\n      const bootModule = window.ERP_INITIAL_MODULE || 'mod1';\n      if (bootModule && bootModule !== 'mod1') {\n        switchModule(bootModule, { skipHistory: true });\n      } else {\n        refreshAll();\n      }\n    };",
        $js
    );
}

file_put_contents($root . '/public/assets/js/erp-prototype.js', $js . "\n");
echo "Wrote public/assets/js/erp-prototype.js (" . strlen($js) . " bytes)\n";

// --- Body segments ---
if (! preg_match('/<body[^>]*>(.*)<\/body>/s', $html, $bodyMatch)) {
    fwrite(STDERR, "Could not extract body\n");
    exit(1);
}
$body = $bodyMatch[1];

// Remove script from body for Blade assembly
$bodyNoScript = preg_replace('/<!-- =+\s*COMPLETE 16-MODULE[\s\S]*$/s', '', $body);
$bodyNoScript = preg_replace('/<script[\s\S]*$/s', '', $bodyNoScript);

// Toast + overlay
if (! preg_match('/(<div id="toast-stack"[\s\S]*?<\/div>\s*<div id="sidebar-overlay"[\s\S]*?<\/div>)/', $bodyNoScript, $toast)) {
    fwrite(STDERR, "Could not extract toast/overlay\n");
    exit(1);
}
file_put_contents($root . '/resources/views/partials/toast.blade.php', trim($toast[1]) . "\n");

// Sidebar
if (! preg_match('/(<aside id="sidebar"[\s\S]*?<\/aside>)/', $bodyNoScript, $sidebar)) {
    fwrite(STDERR, "Could not extract sidebar\n");
    exit(1);
}
$sidebarHtml = $sidebar[1];

// Convert nav buttons to keep onclick (SPA) — also add data-route for Laravel
$sidebarHtml = preg_replace_callback(
    '/<button class="nav-item([^"]*)" id="nav-(mod\d+|spec)" onclick="switchModule\(\'(mod\d+|spec)\'\)">/',
    function ($m) {
        $extra = $m[1];
        $key = $m[2];
        return '<button type="button" class="nav-item' . $extra . '" id="nav-' . $key . '" data-module="' . $key . '" onclick="switchModule(\'' . $key . '\')">';
    },
    $sidebarHtml
);

file_put_contents($root . '/resources/views/partials/sidebar.blade.php', $sidebarHtml . "\n");
echo "Wrote sidebar partial\n";

// Header / topbar
if (! preg_match('/(<header class="topbar"[\s\S]*?<\/header>)/', $bodyNoScript, $header)) {
    fwrite(STDERR, "Could not extract header\n");
    exit(1);
}
file_put_contents($root . '/resources/views/partials/header.blade.php', $header[1] . "\n");
echo "Wrote header partial\n";

// Module sections
$moduleFiles = [
    'mod1' => 'admin-business',
    'mod2' => 'supplier-purchase',
    'mod3' => 'grn-liquid-stock',
    'mod4' => 'freezer-freezing',
    'mod5' => 'frozen-warehouse',
    'mod6' => 'cart-field-sales',
    'mod7' => 'counter-pos',
    'mod8' => 'franchise-partners',
    'mod9' => 'accounts',
    'mod10' => 'expense-cost',
    'mod11' => 'hr-employees',
    'mod12' => 'recruitment-leads',
    'mod13' => 'salary-incentives',
    'mod14' => 'sales-targets-kpi',
    'mod15' => 'reports-bi',
    'mod16' => 'audit-security',
];

foreach ($moduleFiles as $key => $slug) {
    if (! preg_match('/(<section id="view-' . preg_quote($key, '/') . '"[\s\S]*?<\/section>)/', $bodyNoScript, $sec)) {
        fwrite(STDERR, "Could not extract view-{$key}\n");
        exit(1);
    }
    $path = $root . "/resources/views/modules/{$slug}.blade.php";
    file_put_contents($path, $sec[1] . "\n");
    echo "Wrote modules/{$slug}.blade.php\n";
}

// Modals (everything after </div> closing app-shell until end of bodyNoScript)
if (! preg_match('/<!-- =+\s*MODALS FOR CROSS-MODULE ACTIONS[\s\S]*$/s', $bodyNoScript, $modalsBlock)) {
    // Fallback: from first modal id
    if (! preg_match('/(<div id="supplier-pay-modal"[\s\S]*)$/s', $bodyNoScript, $modalsBlock)) {
        fwrite(STDERR, "Could not extract modals\n");
        exit(1);
    }
}
$modals = trim($modalsBlock[0]);
// Strip trailing incomplete leftovers
$modals = preg_replace('/\s+$/', '', $modals);
file_put_contents($root . '/resources/views/partials/modals.blade.php', $modals . "\n");
echo "Wrote modals partial (" . strlen($modals) . " bytes)\n";

echo "Extraction complete.\n";
