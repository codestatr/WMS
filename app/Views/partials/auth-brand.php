<?php
$brandName = wms_brand_name($tenant ?? null);
$brandLogo = $tenant?->get('logo_path');
$brandLogoFile = $brandLogo ? storage_path((string)$brandLogo) : null;
$hasBrandLogo = $brandLogoFile && is_file($brandLogoFile) && @getimagesize($brandLogoFile) !== false;
?>
<?= tenant_brand_css($tenant) ?>
<div class="text-center">
  <?php if ($hasBrandLogo): ?>
    <img src="<?= e(tenant_logo_url($tenant)) ?>" alt="<?= e($brandName) ?>" class="h-14 w-14 object-contain bg-white p-1 mx-auto mb-3" style="border-radius:50%; clip-path:circle(50%);">
  <?php else: ?>
    <!-- ASSET NEEDED: official WMS product logo. Temporary labeled slot until supplied. -->
    <div class="brand-asset-slot brand-asset-slot-auth mx-auto mb-3" role="img" aria-label="Official WMS logo asset needed"><?= t('common.auto.official_logo_needed') ?></div>
  <?php endif; ?>
  <h1 class="text-2xl font-bold text-brand-800"><?= e($brandName) ?></h1>
</div>
