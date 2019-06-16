<?php
require_once __DIR__ . '/../../vendor/autoload.php';
function sendMail($to, $subject, $message, $from = ["system@wkqb.de" => "wkQB"]){
// Create the Transport
$transport = (new Swift_SmtpTransport(getenv("MAIL_HOST"), 465, 'ssl'))
  ->setUsername(getenv("MAIL_USERNAME"))
  ->setPassword(getenv("MAIL_PASSWORD"))
;

// Create the Mailer using your created Transport
$mailer = new Swift_Mailer($transport);

// Create a message
$message = (new Swift_Message($subject))
  ->setFrom($from)
  ->setTo([$to])
  ->setBody($message)
  ;

// Send the message
$result = $mailer->send($message);
return $result;
}
