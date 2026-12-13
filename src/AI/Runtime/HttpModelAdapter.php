<?php
declare(strict_types=1);
namespace RunDef\AI\Runtime;
interface HttpModelAdapter extends ModelAdapter
{
    public function body(array $profile,array $request):array;
    public function countBody(array $body):array;
    public function headers(string $credential):array;
    public function countPath():string;
    public function generatePath():string;
    public function normalize(array $response):array;
    public function fromStream(string $stream):array;
}
