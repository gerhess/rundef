<?php
declare(strict_types=1);
namespace RunDef\Runtime\Mathematics;

use RuntimeException;

/** Small dependency-free PDF typesetter for verified derivations. */
final class MathPaperPdf
{
    public function render(array $proof,string $proofDigest):string
    {
        $claim=$proof['proposition']['left'].' = '.$proof['proposition']['right'];
        $lines=[
            'NOTA MATEMATICA FORMAL',
            $proof['title'],
            'Generada por RunDef; derivacion asistida por IA y verificada por RunDef.',
            '',
            'Resumen',
            'Se demuestra '.$claim.' en los naturales mediante la definicion recursiva de la suma.',
            'Un verificador deterministico comprueba cada igualdad formal. La prosa explicativa',
            'acompaña la demostracion, pero no forma parte del objeto formal verificado.',
            '',
            '1. Enunciado y notacion',
            'Sea N el conjunto de los naturales, con cero 0 y sucesor S. Los numerales abrevian:',
            '1 = S(0), 2 = S(S(0)); en general, cada numeral representa iteraciones de S sobre 0.',
            'La proposicion que se demuestra es: '.$claim.'.',
            '',
            '2. Definicion recursiva de la suma',
            'Para todos los naturales a y b, la suma se define recursivamente en el segundo argumento:',
            '  (A0)  a + 0 = a.',
            '  (AS)  a + S(b) = S(a + b).',
            'La igualdad permite sustituir terminos dentro de las expresiones S y +.',
            '',
            'Teorema 1. '.$claim.'.',
            '',
            'Demostracion.',
            'La siguiente derivacion aplica (AS) y (A0) en el subtermino indicado.',
        ];
        foreach($proof['steps']as$index=>$step){
            $lines[]=($index+1).'.  '.$step['from'].' = '.$step['to'];
            $lines[]='    Regla aplicada: '.$step['rule'].'.';
            $lines[]='    Ruta del subtermino (indices desde 0; [] indica la raiz): '.json_encode($step['path'],JSON_THROW_ON_ERROR).'.';
            $lines[]='    '.$step['explanation'];
        }
        $lines[]='Por lo tanto, '.$claim.'. Queda demostrado.';
        $lines[]='';
        $lines[]='3. Registro de verificacion';
        $lines[]='Verificador: PEANO_ADDITION_RULES. La proposicion se fijo antes de verificar.';
        $lines[]='El verificador analizo cada formula, comprobo la regla y la ruta de reescritura,';
        $lines[]='la continuidad de los pasos y la igualdad entre el ultimo termino y la conclusion.';
        $lines[]='SHA-256 de los datos formales de la prueba: '.$proofDigest;
        $lines[]='';
        $lines[]='4. Alcance y reproducibilidad';
        $lines[]='Esta nota demuestra solo la identidad cerrada indicada en el formalismo anterior.';
        $lines[]='Es un registro pedagogico verificado, no un resultado original ni un articulo arbitrado.';
        $lines[]='La huella identifica exactamente los datos normalizados de la derivacion comprobada.';
        $lines[]='';
        $lines[]='Referencias';
        $lines[]='No se utilizan resultados externos.';
        $wrapped=[];foreach($lines as$line){$line=iconv('UTF-8','Windows-1252//TRANSLIT',$line);if(!is_string($line))throw new RuntimeException('No se pudo representar el texto del paper.');foreach(explode("\n",wordwrap($line,88,"\n",true))as$part)$wrapped[]=$part;}
        $pages=array_chunk($wrapped,58);if(count($pages)>10)throw new RuntimeException('El paper supera el límite de páginas.');
        $objects=[];$objects[1]='<< /Type /Catalog /Pages 2 0 R >>';$kids=[];$pageCount=count($pages);$fontId=3+2*$pageCount;$objects[$fontId]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        foreach($pages as$i=>$page){$pageId=3+2*$i;$contentId=$pageId+1;$kids[]=$pageId.' 0 R';$stream="BT\n/F1 9.5 Tf\n50 790 Td\n12.5 TL\n";foreach($page as$line)$stream.='('.$this->escape($line).") Tj\nT*\n";$stream.="ET\n";$objects[$pageId]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 '.$fontId.' 0 R >> >> /Contents '.$contentId.' 0 R >>';$objects[$contentId]='<< /Length '.strlen($stream)." >>\nstream\n".$stream."endstream";}
        $objects[2]='<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.$pageCount.' >>';ksort($objects);$pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[0];$max=max(array_keys($objects));
        for($id=1;$id<=$max;$id++){$offsets[$id]=strlen($pdf);$pdf.=$id." 0 obj\n".($objects[$id]??'null')."\nendobj\n";}
        $xref=strlen($pdf);$pdf.="xref\n0 ".($max+1)."\n0000000000 65535 f \n";for($id=1;$id<=$max;$id++)$pdf.=sprintf('%010d 00000 n ', $offsets[$id])."\n";$pdf.="trailer\n<< /Size ".($max+1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
        if(strlen($pdf)>524288)throw new RuntimeException('El PDF excede el tamaño máximo.');return$pdf;
    }
    private function escape(string$text):string{return str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$text);}
}
