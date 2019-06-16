<?php

const ARGON_PARAMS = [
  "memory_cost" => 16384,
  "time_cost" => 6,
  "threads" => 4
];


function random_str($length, $keyspace = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ')
{
    $pieces = [];
    $max = mb_strlen($keyspace, '8bit') - 1;
    for ($i = 0; $i < $length; ++$i) {
        $pieces []= $keyspace[random_int(0, $max)];
    }
    return implode('', $pieces);
}

function hashPassword($password){
    return password_hash($password, PASSWORD_ARGON2ID, ARGON_PARAMS);
}

function decryptSodiumPw($nonce, $input){
  $key = base64_decode(getenv("SODIUM_KEY"));
  return sodium_crypto_stream_xor(base64_decode($input), base64_decode($nonce), $key);
}

function encryptSodiumPw($input, $nonce=null){
  $key = base64_decode(getenv("SODIUM_KEY"));
  $nonce = $nonce ?? random_bytes(24);
  return ["nonce" => base64_encode($nonce), "password" => base64_encode(sodium_crypto_stream_xor($input , $nonce , $key))];
}

