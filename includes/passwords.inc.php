<?php

const ARGON_PARAMS = \Wkqb\Password::ARGON_PARAMS;


function hashPassword($password){
    return \Wkqb\Password::hash((string) $password);
}

function decryptSodiumPw($nonce, $input){
  $key = base64_decode($_ENV["SODIUM_KEY"]);
  return sodium_crypto_stream_xor(base64_decode($input), base64_decode($nonce), $key);
}

function encryptSodiumPw($input, $nonce=null){
  $key = base64_decode($_ENV["SODIUM_KEY"]);
  $nonce = $nonce ?? random_bytes(24);
  return ["nonce" => base64_encode($nonce), "password" => base64_encode(sodium_crypto_stream_xor($input , $nonce , $key))];
}

