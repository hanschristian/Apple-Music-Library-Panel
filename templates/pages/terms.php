<?php
// Groupings, languages and countries: genres have blocks of their own.
$blocks = require dirname(__DIR__) . '/blocks/listing.php';
$blocks['header']($page);
$blocks['list']($page);
