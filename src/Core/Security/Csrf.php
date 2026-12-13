<?php
declare(strict_types=1);
namespace RunDef\Core\Security;
final class Csrf{public static function token():string{if(empty($_SESSION['_csrf']))$_SESSION['_csrf']=bin2hex(random_bytes(24));return$_SESSION['_csrf'];}public static function validate(?string$token):bool{return is_string($token)&&hash_equals(self::token(),$token);}}

