<?php
declare(strict_types=1);
function researchDefinitions(): array
{
    return json_decode(file_get_contents(dirname(__DIR__,2).'/app/definitions/mathematical-research.json'),true,512,JSON_THROW_ON_ERROR)['definitions'];
}
function researchCode(): string
{
    return <<<'PYCODE'
def run(data):
    from math import isqrt
    for n in range(data["start"], data["end"] + 1):
        value = n * n + n + 41
        for factor in range(2, isqrt(value) + 1):
            if value % factor == 0:
                return {"n": n, "value": value, "factor": factor}
    raise ValueError("No counterexample found in the declared interval")
PYCODE;
}
