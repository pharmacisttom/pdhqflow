<?php

declare(strict_types=1);

// Entry point for the intranet deployment under /pdhqflow/.
header('Cache-Control: no-store');
header('Location: /pdhqflow/intranet/public/', true, 302);
exit;
