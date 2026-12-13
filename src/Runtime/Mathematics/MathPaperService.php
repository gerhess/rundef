<?php
declare(strict_types=1);
namespace RunDef\Runtime\Mathematics;

use RunDef\Core\Database\Database;
use RunDef\Core\Http\Response;
use RunDef\Integration\SecretVault;
use RunDef\Runtime\ExecutionContext;
use RunDef\Runtime\RuntimeAuthorization;
use RunDef\Support\Uuid;
use RuntimeException;

/** Stores only proof-checked papers and ties every download to its source run. */
final class MathPaperService
{
    public function __construct(private Database $db,private SecretVault $vault,private RuntimeAuthorization $authorization,private string $app,private string $environment,private bool $configuredKey){}

    public function create(array $candidate,array $expected,array $run,ExecutionContext $context):array
    {
        if(!$this->configuredKey)throw new RuntimeException('Math papers require a private artifact key.');
        $proof=(new PeanoProofVerifier())->verify($candidate,$expected);$json=json_encode($proof,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR);
        if(strlen($json)>131072)throw new RuntimeException('Verified proof exceeds the storage limit.');$proofDigest=hash('sha256',$json);$pdf=(new MathPaperPdf())->render($proof,$proofDigest);$pdfHash=hash('sha256',$pdf);
        if((new \finfo(FILEINFO_MIME_TYPE))->buffer($pdf)!=='application/pdf')throw new RuntimeException('Rendered paper is not a valid PDF.');
        $this->authorization->assert('runtime.process.execute',$context,(string)$run['process_reference']);
        $used=$this->db->fetchOne('SELECT COALESCE(SUM(byte_size),0) AS bytes,COUNT(*) AS n FROM mathematical_papers WHERE application_id=:app AND environment=:env',['app'=>$this->app,'env'=>$this->environment]);
        if((int)$used['n']>=10000||(int)$used['bytes']+strlen($pdf)>52428800)throw new RuntimeException('Math paper storage quota exceeded.');
        $id=Uuid::v4();$this->db->execute('INSERT INTO mathematical_papers(id,application_id,environment,instance_id,release_id,process_reference,title,proposition,proof_digest,sha256,byte_size,ciphertext,created_at) VALUES(:id,:app,:env,:run,:release,:process,:title,:proposition,:proof,:sha,:size,:cipher,NOW())',[
            'id'=>$id,'app'=>$this->app,'env'=>$this->environment,'run'=>$run['instance_id'],'release'=>$run['release_id'],'process'=>$run['process_reference'],'title'=>$proof['title'],'proposition'=>$proof['proposition']['left'].' = '.$proof['proposition']['right'],'proof'=>$proofDigest,'sha'=>$pdfHash,'size'=>strlen($pdf),'cipher'=>$this->vault->seal($pdf)]);
        return ['paper_id'=>$id,'title'=>$proof['title'],'proposition'=>$proof['proposition']['left'].' = '.$proof['proposition']['right'],'verified'=>true,'verification'=>'PEANO_ADDITION_RULES','proof_sha256'=>$proofDigest,'pdf_sha256'=>$pdfHash,'mime_type'=>'application/pdf','size'=>strlen($pdf)];
    }

    private function row(string$id):array
    {
        if(!preg_match('/^[0-9a-f-]{36}$/D',$id))throw new RuntimeException('Invalid paper identifier.');
        $row=$this->db->fetchOne('SELECT id,application_id,environment,instance_id,release_id,process_reference,title,proposition,proof_digest,sha256,byte_size,created_at FROM mathematical_papers WHERE id=:id AND application_id=:app AND environment=:env',['id'=>$id,'app'=>$this->app,'env'=>$this->environment]);
        if(!$row)throw new RuntimeException('Mathematical paper not found.');return$row;
    }
    private function readable(array$row,ExecutionContext$context):void{$this->authorization->assert('runtime.runs.read',$context,$row['process_reference']);}
    public function detail(string$id,ExecutionContext$context):array{$row=$this->row($id);$this->readable($row,$context);$row['byte_size']=(int)$row['byte_size'];$row['verified']=true;$row['verification']='PEANO_ADDITION_RULES';$row['mime_type']='application/pdf';return$row;}
    public function download(string$id,ExecutionContext$context):Response
    {
        $row=$this->row($id);$this->readable($row,$context);if(!$this->configuredKey)throw new RuntimeException('Paper download requires a private key.');$data=$this->db->fetchOne('SELECT ciphertext FROM mathematical_papers WHERE id=:id AND application_id=:app AND environment=:env',['id'=>$id,'app'=>$this->app,'env'=>$this->environment]);$pdf=$this->vault->unseal($data['ciphertext']);
        if(strlen($pdf)!==(int)$row['byte_size']||!hash_equals($row['sha256'],hash('sha256',$pdf))||!str_starts_with($pdf,'%PDF-'))throw new RuntimeException('Mathematical paper integrity check failed.');
        return new Response($pdf,200,['Content-Type'=>'application/pdf','Content-Length'=>(string)strlen($pdf),'Content-Disposition'=>'attachment; filename="math-paper_'.$row['id'].'.pdf"','Cache-Control'=>'no-store, private','X-Content-Type-Options'=>'nosniff','Content-Security-Policy'=>"sandbox; default-src 'none'; frame-ancestors 'none'",'X-Frame-Options'=>'DENY','Referrer-Policy'=>'no-referrer']);
    }
}
