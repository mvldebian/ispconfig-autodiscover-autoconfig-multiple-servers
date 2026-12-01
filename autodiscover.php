<?php

require __DIR__ . '/lib/lookup.php';

header('Content-Type: application/xml; charset=utf-8');

$data  = file_get_contents('php://input');
$email = '';
if (preg_match('/<EMailAddress>(.*?)<\/EMailAddress>/i', (string)$data, $m)) {
    $email = trim($m[1]);
}

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    exit('E-mail invalido.');
}

$domain    = substr(strrchr($email, '@'), 1);
$mail_host = resolve_mail_host($domain);

if ($mail_host === null) {
    http_response_code(404);
    exit('Dominio nao encontrado em nenhum painel.');
}

$imap_port = 993;
$smtp_port = 465;
?>
<?xml version="1.0" encoding="utf-8"?>
<Autodiscover xmlns="http://schemas.microsoft.com/exchange/autodiscover/responseschema/2006">
  <Response xmlns="http://schemas.microsoft.com/exchange/autodiscover/outlook/responseschema/2006a">
    <Account>
      <AccountType>email</AccountType>
      <Action>settings</Action>
      <Protocol>
        <Type>IMAP</Type>
        <Server><?php echo htmlspecialchars($mail_host); ?></Server>
        <Port><?php echo $imap_port; ?></Port>
        <SSL>on</SSL>
        <AuthRequired>on</AuthRequired>
        <SPA>off</SPA>
        <LoginName><?php echo htmlspecialchars($email); ?></LoginName>
      </Protocol>
      <Protocol>
        <Type>SMTP</Type>
        <Server><?php echo htmlspecialchars($mail_host); ?></Server>
        <Port><?php echo $smtp_port; ?></Port>
        <SSL>on</SSL>
        <AuthRequired>on</AuthRequired>
        <SPA>off</SPA>
        <LoginName><?php echo htmlspecialchars($email); ?></LoginName>
      </Protocol>
    </Account>
  </Response>
</Autodiscover>
