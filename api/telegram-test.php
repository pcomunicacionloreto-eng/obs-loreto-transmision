<?php
require __DIR__ . '/../lib/telegram.php';
var_dump(telegram_send("OBS Panel: prueba de Telegram OK. " . date('c')));
