<!DOCTYPE html>
<html lang="<?= e($locale ?? 'en') ?>" dir="<?= ($isRtl ?? false) ? 'rtl' : 'ltr' ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title ?? 'WMS') ?> | <?= e(wms_brand_name($tenant ?? null)) ?></title>
  <?= tenant_brand_css($tenant ?? null) ?>
  <style>
    /* Low-data: pure inline CSS, no external files */
    :root{
      --ld-bg:<?= theme_color('bg') ?>;
      --ld-surface:<?= theme_color('surface') ?>;
      --ld-surface-tint:<?= theme_color('surface-tint') ?>;
      --ld-text:<?= theme_color('text') ?>;
      --ld-muted:<?= theme_color('text-muted') ?>;
      --ld-primary:var(--primary,<?= theme_color('sidebar-bg') ?>);
      --ld-on-primary:var(--on-primary,<?= theme_color('sidebar-text') ?>);
      --ld-border:<?= theme_color('surface-border') ?>;
      --ld-input-border:<?= theme_color('input-border') ?>;
      --success-bg:<?= theme_color('success-bg') ?>;
      --success-text:<?= theme_color('success-text') ?>;
      --warning-bg:<?= theme_color('warning-bg') ?>;
      --warning-text:<?= theme_color('warning-text') ?>;
      --warning-border:<?= theme_color('warning-border') ?>;
      --danger-bg:<?= theme_color('danger-bg') ?>;
      --danger-text:<?= theme_color('danger-text') ?>;
      --header-muted:color-mix(in srgb,var(--ld-on-primary) 80%,transparent)
    }
    *{box-sizing:border-box;margin:0;padding:0}
    body{font-family:sans-serif;font-size:16px;line-height:1.5;color:var(--ld-text);background:var(--ld-bg);max-width:640px;margin:0 auto;padding:8px}
    a{color:var(--ld-primary)}
    h1{font-size:1.25rem;margin:8px 0}
    h2{font-size:1.1rem;margin:6px 0}
    .hdr{background:var(--ld-primary);color:var(--ld-on-primary);padding:10px 12px;margin:-8px -8px 12px -8px;display:flex;justify-content:space-between;align-items:center;gap:10px;border-bottom:3px solid color-mix(in srgb,var(--ld-on-primary) 34%,var(--ld-primary));box-shadow:0 4px 14px rgb(15 23 42 / .14)}
    .hdr-brand{display:flex;align-items:center;gap:9px;color:var(--ld-on-primary)!important;font-weight:bold;text-decoration:none;min-width:0}
    .hdr-mark{display:grid;place-items:center;width:34px;height:34px;flex:none;overflow:hidden;border-radius:9px;background:color-mix(in srgb,var(--ld-on-primary) 14%,transparent)}
    .hdr-mark img{width:100%;height:100%;object-fit:contain;padding:3px;background:#fff}
    .hdr-actions{display:flex;gap:8px;align-items:center;justify-content:flex-end;flex-wrap:wrap}
    .hdr-actions a{color:var(--header-muted);font-size:.8rem;text-decoration:none}
    .hdr-actions a:hover{color:var(--ld-on-primary);text-decoration:underline}
    .nav{display:flex;flex-wrap:wrap;gap:4px;margin-bottom:8px}
    .nav a{border:1px solid var(--ld-border);padding:3px 8px;font-size:.85rem;border-radius:3px;text-decoration:none;color:var(--ld-text)}
    .nav a.active{background:var(--ld-primary);color:var(--ld-on-primary);border-color:var(--ld-primary)}
    .card{border:1px solid var(--ld-border);padding:8px;margin-bottom:8px;border-radius:3px;background:var(--ld-surface)}
    table{width:100%;border-collapse:collapse;font-size:.9rem}
    th,td{border:1px solid var(--ld-border);padding:4px 6px;text-align:left}
    th{background:var(--ld-surface-tint)}
    input,select,textarea{border:1px solid var(--ld-input-border);background:var(--ld-surface);color:var(--ld-text);padding:4px 6px;width:100%;font-size:.9rem;margin-bottom:4px;border-radius:2px}
    button,.btn{background:var(--ld-primary);color:var(--ld-on-primary);border:none;padding:6px 12px;cursor:pointer;font-size:.9rem;border-radius:3px}
    .btn-sec{background:var(--ld-surface);color:var(--ld-text);border:1px solid var(--ld-input-border)}
    .msg{padding:6px 8px;margin-bottom:6px;border-left:3px solid var(--success-text);background:var(--success-bg)}
    .msg.err{border-color:var(--danger-text);background:var(--danger-bg);color:var(--danger-text)}
    .lbl{font-size:.8rem;color:var(--ld-muted);display:block;margin-bottom:2px}
    .muted{color:var(--ld-muted);font-size:.85rem}
    .badge{font-size:.75rem;padding:1px 5px;border:1px solid var(--ld-border);border-radius:2px}
    .badge.ok{border-color:var(--success-text);color:var(--success-text)}
    .badge.warn{border-color:var(--warning-text);color:var(--warning-text)}
    .badge.err{border-color:var(--danger-text);color:var(--danger-text)}
    .toggle-ld{font-size:.75rem;color:var(--ld-muted)}
    .ui-icon{display:inline-block;width:1em;height:1em;vertical-align:-.125em;flex:none}
  </style>
</head>
<body>
  <div class="hdr">
    <a href="<?= ($customer ?? null) ? '/portal' : '/dashboard' ?>" class="hdr-brand">
      <span class="hdr-mark">
        <?php if (tenant_logo_url($tenant ?? null)): ?>
          <img src="<?= e(tenant_logo_url($tenant ?? null)) ?>" alt="">
        <?php else: ?>
          <?= e(mb_strtoupper(mb_substr(wms_brand_name($tenant ?? null), 0, 1))) ?>
        <?php endif; ?>
      </span>
      <?= e(wms_brand_name($tenant ?? null)) ?>
    </a>
    <div class="hdr-actions">
      <?php if ($customer ?? null): ?>
        <a href="/portal/logout"><?= e(($customer['name'] ?? '')) ?> · Out</a>
      <?php elseif ($user ?? null): ?>
        <a href="/logout"><?= e($user['name'] ?? '') ?> · Out</a>
      <?php endif; ?>
      <a href="<?= e($_SERVER['REQUEST_URI'] ?? '/') ?>?low_data=0" class="toggle-ld"><?= t('common.auto.full_site') ?></a>
    </div>
  </div>

  <?php if ($flash = \App\Core\Session::flash('success')): ?>
    <div class="msg"><?= ui_icon('check') ?> <?= e($flash) ?></div>
  <?php endif; ?>
  <?php if ($flash = \App\Core\Session::flash('error')): ?>
    <div class="msg err"><?= ui_icon('close') ?> <?= e($flash) ?></div>
  <?php endif; ?>
  <?php if ($flash = \App\Core\Session::flash('warning')): ?>
    <div class="msg" style="border-color:var(--warning-border);background:var(--warning-bg)"><?= ui_icon('alert') ?> <?= e($flash) ?></div>
  <?php endif; ?>

  <?= $content ?? '' ?>

  <hr style="margin-top:16px;border:none;border-top:1px solid var(--ld-border)">
  <p class="muted" style="margin-top:4px">
    <a href="?low_data=0"><?= t('common.auto.switch_to_full_site') ?></a> ·
    <a href="/faq">Help</a>
    <?php if ($tenant?->footerCreditVisible()): ?> · <?= e(footer_credit_text($locale ?? null)) ?><?php endif; ?>
  </p>
</body>
</html>
