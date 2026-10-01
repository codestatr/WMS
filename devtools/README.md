# Local diagnostics

These scripts are kept outside `public/` and refuse non-CLI execution. Run them from the project root with PHP only against a disposable development database:

```bash
php devtools/diag.php
php devtools/diag2.php
php devtools/dashboard_test.php
php devtools/check_tables.php
php devtools/get_cols.php
php devtools/seed_demo.php
```

`seed_demo.php` inserts demonstration records. Do not point it at production data.
