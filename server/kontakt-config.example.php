<?php
// VZOR nastavení pro public/send.php (odesílání poptávek z kontaktního formuláře).
//
// Kopii tohoto souboru se skutečným heslem nahrát na Forpsi do složky data/
// (vedle složky www/) pod názvem kontakt-config.php — přes WebFTP/net2ftp
// v administraci Forpsi. Ze složky data/ není soubor z webu dostupný.
//
// Skutečné heslo NIKDY nedávat do tohoto souboru ani jinam do Gitu —
// repozitář je veřejný.
return [
    'smtp_host' => 'smtp.forpsi.com',
    'smtp_port' => 465,
    // schránka, přes kterou web odesílá (doporučeno samostatná, např. web@tri-grid.cz)
    'smtp_user' => 'web@tri-grid.cz',
    'smtp_pass' => 'SEM-HESLO-SCHRANKY',
    // kam poptávky chodí
    'to' => 'info@tri-grid.cz',
    // ověření SSL certifikátu SMTP serveru; vypnout (false) jen kdyby
    // odesílání selhávalo na chybě certifikátu
    'smtp_verify_peer' => true,
];
