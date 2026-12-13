<?php
declare(strict_types=1);
namespace RunDef\Runtime\Mathematics;

use RuntimeException;

/** Verifies closed-natural addition derivations using Peano's recursive addition rules. */
final class PeanoProofVerifier
{
    public function verify(array $proof,array $expected):array
    {
        if(array_diff(array_keys($proof),['title','proposition','steps'])||array_diff(array_keys($proof['proposition']??[]),['left','right']))throw new RuntimeException('Proof contains unsupported fields.');
        $title=$proof['title']??null;$proposition=$proof['proposition']??null;$steps=$proof['steps']??null;
        if(!is_string($title)||trim($title)===''||mb_strlen($title)>180||!is_array($proposition)||!is_array($steps)||!array_is_list($steps)||count($steps)<1||count($steps)>100)throw new RuntimeException('Proof metadata is invalid or out of bounds.');
        $left=$this->parse($proposition['left']??null);$right=$this->parse($proposition['right']??null);
        if($this->parse($expected['left']??null)!==$left||$this->parse($expected['right']??null)!==$right)throw new RuntimeException('Proof proposition differs from the requested claim.');
        $current=$left;$verified=[];
        foreach($steps as$index=>$step){
            if(!is_array($step)||array_diff(array_keys($step),['from','to','rule','path','explanation'])||!is_string($step['from']??null)||!is_string($step['to']??null)||!is_string($step['rule']??null)||!is_array($step['path']??null)||!array_is_list($step['path'])||!is_string($step['explanation']??null)||trim($step['explanation'])===''||mb_strlen($step['explanation'])>1200)throw new RuntimeException('Proof step '.($index+1).' is invalid.');
            if($this->parse($step['from'])!==$current)throw new RuntimeException('Proof step '.($index+1).' does not continue from the previous formula.');
            $rule=strtoupper($step['rule']);$target=$this->at($current,$step['path']);
            $replacement=match($rule){
                'ADD_SUCCESSOR'=>$this->addSuccessor($target),
                'ADD_ZERO'=>$this->addZero($target),
                'NORMALIZE_NUMERAL'=>$this->normalize($target),
                default=>throw new RuntimeException('Unsupported proof rule: '.$rule),
            };
            $next=$this->replace($current,$step['path'],$replacement);
            if($this->parse($step['to'])!==$next)throw new RuntimeException('Proof step '.($index+1).' does not follow from rule '.$rule.'.');
            $verified[]=['from'=>$step['from'],'to'=>$step['to'],'rule'=>$rule,'path'=>$step['path'],'explanation'=>trim($step['explanation'])];$current=$next;
        }
        if($current!==$right)throw new RuntimeException('The derivation does not reach the proposition conclusion.');
        return ['title'=>trim($title),'proposition'=>['left'=>$proposition['left'],'right'=>$proposition['right']],'steps'=>$verified,'verified'=>true,'verification'=>'PEANO_ADDITION_RULES'];
    }

    private function parse($source):array
    {
        if(!is_string($source)||$source===''||strlen($source)>2048)throw new RuntimeException('Formula must be a short text expression.');
        $compact=preg_replace('/\s+/u','',$source);preg_match_all('/S|[0-9]+|[()+]/',$compact,$matches);$tokens=$matches[0];
        if(implode('',$tokens)!==$compact||count($tokens)>512)throw new RuntimeException('Formula contains unsupported notation.');
        $index=0;$nodes=0;$parseExpression=null;$parseAtom=null;
        $parseAtom=function()use(&$parseAtom,&$parseExpression,&$tokens,&$index,&$nodes):array{
            if(++$nodes>512)throw new RuntimeException('Formula is too complex.');$token=$tokens[$index]??null;
            if($token==='S'){$index++;if(($tokens[$index++]??null)!=='(')throw new RuntimeException('Successor requires S(term).');$child=$parseExpression();if(($tokens[$index++]??null)!==')')throw new RuntimeException('Unbalanced successor formula.');return['succ',$child];}
            if($token==='('){$index++;$inner=$parseExpression();if(($tokens[$index++]??null)!==')')throw new RuntimeException('Unbalanced formula.');return$inner;}
            if(is_string($token)&&ctype_digit($token)){$index++;$value=(int)$token;if((string)$value!==$token||$value>10000)throw new RuntimeException('Numerals are limited to 0..10000.');return$this->numeral($value);}
            throw new RuntimeException('Expected a natural numeral, successor, or parenthesized formula.');
        };
        $parseExpression=function()use(&$parseAtom,&$tokens,&$index,&$nodes):array{$node=$parseAtom();while(($tokens[$index]??null)==='+'){$index++;$node=['add',$node,$parseAtom()];if(++$nodes>512)throw new RuntimeException('Formula is too complex.');}return$node;};
        $ast=$parseExpression();if($index!==count($tokens))throw new RuntimeException('Formula has trailing notation.');return$ast;
    }
    private function numeral(int $value):array{$node=['zero'];for($i=0;$i<$value;$i++)$node=['succ',$node];return$node;}
    private function addSuccessor(array $term):array{if(($term[0]??null)!=='add'||($term[2][0]??null)!=='succ')throw new RuntimeException('ADD_SUCCESSOR requires a + S(b).');return['succ',['add',$term[1],$term[2][1]]];}
    private function addZero(array $term):array{if(($term[0]??null)!=='add'||($term[2][0]??null)!=='zero')throw new RuntimeException('ADD_ZERO requires a + 0.');return$term[1];}
    private function normalize(array $term):array{if($this->containsAddition($term))throw new RuntimeException('NORMALIZE_NUMERAL applies only after addition is reduced.');return$this->numeral($this->value($term));}
    private function containsAddition(array $term):bool{if(($term[0]??null)==='add')return true;foreach(array_slice($term,1)as$child)if(is_array($child)&&$this->containsAddition($child))return true;return false;}
    private function value(array $term):int{return match($term[0]??null){'zero'=>0,'succ'=>1+$this->value($term[1]),'add'=>$this->value($term[1])+$this->value($term[2]),default=>throw new RuntimeException('Invalid natural term.')};}
    private function at(array $term,array $path):array{foreach($path as$part){if(!is_int($part)||!isset($term[$part+1])||!is_array($term[$part+1]))throw new RuntimeException('Proof rewrite path is invalid.');$term=$term[$part+1];}return$term;}
    private function replace(array $term,array $path,array $replacement):array{if(!$path)return$replacement;$part=array_shift($path);if(!is_int($part)||!isset($term[$part+1])||!is_array($term[$part+1]))throw new RuntimeException('Proof rewrite path is invalid.');$term[$part+1]=$this->replace($term[$part+1],$path,$replacement);return$term;}
}
