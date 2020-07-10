<?php
require_once __DIR__ . '/../../vendor/autoload.php';
function sendMail($to, $subject, $message, $from = ["system@wkqb.de" => "wkQB"]){
// Create the Transport
$transport = (new Swift_SmtpTransport($_ENV["MAIL_HOST"], 587, 'tls'))
  ->setUsername($_ENV["MAIL_USERNAME"])
  ->setPassword($_ENV["MAIL_PASSWORD"])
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
