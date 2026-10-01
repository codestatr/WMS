<section class="max-w-4xl mx-auto space-y-4">
  <h1 class="text-2xl font-bold"><?= te('action.search') ?: 'Search' ?></h1>
  <form action="/search" method="GET" role="search" class="card flex gap-2 items-end">
    <div class="flex-1">
      <label for="search-query" class="form-label"><?= te('action.search') ?: 'Search' ?></label>
      <input id="search-query" type="search" name="q" value="<?= e($query) ?>" class="form-input" autofocus>
    </div>
    <button class="btn-primary" type="submit"><?= te('action.search') ?: 'Search' ?></button>
  </form>

  <?php if ($query === ''): ?>
    <p class="card text-muted">Enter a name, phone number, email, property, or invoice number.</p>
  <?php elseif (!$results): ?>
    <p class="card text-muted">No matching records found.</p>
  <?php else: ?>
    <?php foreach ($results as $group => $rows): ?>
      <?php if (!$rows) continue; ?>
      <section class="card">
        <h2 class="font-semibold mb-3"><?= e($group) ?></h2>
        <ul class="divide-y">
          <?php foreach ($rows as $row): ?>
            <li class="py-2"><a class="text-link hover:underline" href="<?= e($row['url']) ?>"><?= e($row['title']) ?></a>
              <?php if (!empty($row['detail'])): ?><span class="text-sm text-muted"> · <?= e($row['detail']) ?></span><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endforeach; ?>
  <?php endif; ?>
</section>
