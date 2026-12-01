<?php

require __DIR__ . '/lib/lookup.php';

header('Content-Type: application/xml; charset=utf-8');

$email = $_GET['emailaddress'] ?? $_GET['email'] ?? '';

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    exit('E-mail invalido.');
}

$domain    = substr(strrchr($email, '@'), 1);
$mail_host = resolve_mail_host($domain);

if ($mail_host === null) {
    http_response_code(404);
    exit('Dominio nao encontrado.');
}
?>
<?xml version="1.0" encoding="UTF-8"?>
<clientConfig version="1.1">
  <emailProvider id="<?php echo htmlspecialchars($domain); ?>">
    <domain><?php echo htmlspecialchars($domain); ?></domain>
    <displayName>E-mail <?php echo htmlspecialchars($domain); ?></displayName>
    <displayShortName><?php echo htmlspecialchars($domain); ?></displayShortName>

    <incomingServer type="imap">
      <hostname><?php echo htmlspecialchars($mail_host); ?></hostname>
      <port>993</port>
      <socketType>SSL</socketType>
      <authentication>password-cleartext</authentication>
      <username>%EMAILADDRESS%</username>
    </incomingServer>

    <outgoingServer type="smtp">
      <hostname><?php echo htmlspecialchars($mail_host); ?></hostname>
      <port>587</port>
      <socketType>STARTTLS</socketType>
      <authentication>password-cleartext</authentication>
      <username>%EMAILADDRESS%</username>
    </outgoingServer>
  </emailProvider>
</clientConfig>
