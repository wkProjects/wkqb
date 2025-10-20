<?php
require_once __DIR__ . '/../../vendor/autoload.php';

use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;

function sendMail($to, $subject, $message){
// Create the Transport
$transport = Transport::fromDsn($_ENV['MAILER_DSN']);
//$transport = Transport::fromDsn("smtp://${urlencode($_ENV['MAIL_USERNAME'])}:$");


// Create the Mailer using your created Transport
$mailer = new Mailer($transport);

// Create a message
$message = (new Email())
  ->from(new Address("system@wkqb.de", "wkQB"))
  ->to($to)
  ->subject($subject)
  ->text($message)
  ;

// Send the message
    try {
        $mailer->send($message);
    } catch (Exception $e) {
        return false;
    }
    return true;
}
