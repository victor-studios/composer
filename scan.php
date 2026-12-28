<?php
// usage: php scan.php <shard> <shards> <corpus dir...>
require 'vendor/autoload.php';
error_reporting(E_ALL); ini_set('memory_limit','3G');
set_error_handler(function($n,$m,$f,$l){ if(!(error_reporting()&$n)) return true; throw new ErrorException($m,0,$n,$f,$l); });
use PhpCsFixer\Tokenizer\Tokens; use PhpCsFixer\FixerFactory; use PhpCsFixer\WhitespacesFixerConfig;
[$_, $shard,$shards]=$argv; $dirs=array_slice($argv,3);
$parser=(new PhpParser\ParserFactory())->createForNewestSupportedVersion(); $dumper=new PhpParser\NodeDumper(['dumpComments'=>false]);
$fac=new FixerFactory(); $fac->registerBuiltInFixers(); $fixers=[];
foreach($fac->getFixers() as $f){ if($f instanceof PhpCsFixer\Fixer\DeprecatedFixerInterface) continue; if($f instanceof PhpCsFixer\Fixer\WhitespacesAwareFixerInterface) $f->setWhitespacesConfig(new WhitespacesFixerConfig()); if($f instanceof PhpCsFixer\Fixer\ConfigurableFixerInterface){ try{$f->configure($f->getName()==='header_comment'?['header'=>'H']:[]);}catch(Throwable $e){continue;} } $fixers[$f->getName()]=$f;
 if($f instanceof PhpCsFixer\Fixer\ConfigurableFixerInterface){ foreach($f->getConfigurationDefinition()->getOptions() as $o){ $vals=[]; $def=$o->hasDefault()?$o->getDefault():null; foreach($o->getAllowedValues()??[] as $v){ if($v instanceof PhpCsFixer\FixerConfiguration\AllowedValueSubset) $vals[]=$v->getAllowedValues(); elseif(is_scalar($v)) $vals[]=$v; } if(!$vals && in_array('bool',$o->getAllowedTypes()??[],true)) $vals=[true,false];
  foreach($vals as $v){ if($v===$def) continue; $g=clone $f; if($g instanceof PhpCsFixer\Fixer\WhitespacesAwareFixerInterface) $g->setWhitespacesConfig(new WhitespacesFixerConfig()); try{ @$g->configure([$o->getName()=>$v]); }catch(Throwable $e){continue;} $fixers[$f->getName().'{'.$o->getName().'='.substr(json_encode($v),0,40).'}']=$g; } } } }
$comm=function(string $c){ $r=[]; foreach(token_get_all($c) as $t) if(is_array($t)&&in_array($t[0],[T_COMMENT,T_DOC_COMMENT],true)) $r[]=preg_replace('/[\s*\/#]+/','',$t[1]); sort($r); return $r; };
$skipAst='/^(elseif|constant_case|combine_consecutive_unsets|combine_consecutive_issets|class_reference_name_casing|global_namespace_import|fully_qualified_strict_types|yoda_style|stringable|standardize_|single_trait|single_import|single_class_element|simplified_null|return_assignment|ordered_|no_useless_return|no_useless_else|no_useless_concat|no_unused_imports|no_mixed_echo|native_type|native_function_casing|modifier_keywords|magic_|lambda_not|increment_style|group_import|nullable_type|no_superfluous_elseif|no_null_prop|list_syntax|long_to|empty_loop|lowercase_|no_alias_lang|full_opening|echo_tag|no_empty_statement|blank_line_after_opening_tag|visibility_required|heredoc_|line_ending|integer_literal_case|types_spaces|encoding|single_blank_line_at_eof|no_closing_tag|linebreak_after_opening_tag)/';
$left=microtime(true)+1450;
$files=[]; foreach($dirs as $d) foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d,FilesystemIterator::SKIP_DOTS)) as $x) if(preg_match('/\.(phpt|php)$/',(string)$x)) $files[]=(string)$x;
sort($files); $n=0; $out=[];
$ast=function(string $c) use($parser,$dumper){ return $dumper->dump($parser->parse($c)); };
$run=function(string $c){ $d=sys_get_temp_dir().'/r'.getmypid(); @mkdir($d); $f="$d/t.php"; file_put_contents($f,$c); $o=[]; exec('cd '.$d.' && timeout 5 php -d display_errors=1 -d html_errors=0 -d error_reporting=-1 -d memory_limit=128M t.php 2>&1 </dev/null',$o,$rc); if($rc===124) return null; return preg_replace(['/ on line \d+/','/php:\d+/','/php\(\d+\)/','/line \d+/','/#\d+/','/@anonymous.*?(?=["\s\'(:]|$)/m','/0x[0-9a-f]+/'],' N',implode("\n",$o)).' rc'.$rc; };
foreach($files as $i=>$file){ if($i%$shards!=$shard) continue; $src=file_get_contents($file); if(str_ends_with($file,'.phpt')){ if(!preg_match('/^--FILE--\R(.*?)(?=^--[A-Z_]+--\s*$)/ms',$src,$m)) continue; $src=$m[1]; }
 if(strlen($src)>45000||!str_contains($src,'<?php')) continue;
 try{ $a=$ast($src); Tokens::clearCache(); Tokens::fromCode($src)->isMonolithicPhp(); }catch(Throwable $e){ continue; } $q=sys_get_temp_dir().'/v'.getmypid().'.php'; file_put_contents($q,$src); exec('php -d short_open_tag=0 -l '.$q.' 2>&1',$oo,$rc); if($rc!==0||microtime(true)>$left) continue; $n++; $ca=$comm($src); $base=null;
 foreach($fixers as $name=>$f){ if($f->isRisky()||!preg_match($skipAst,$name)) continue; try{ Tokens::clearCache(); $t=Tokens::fromCode($src); if(!$f->isCandidate($t)) continue; $f->fix(new SplFileInfo(__DIR__.'/Foo.php'),$t); $new=$t->generateCode(); if($new===$src) continue; }catch(Throwable $e){ $out[]=[$name,'CRASH',$file,substr($e->getMessage(),0,110).' '.basename($e->getFile()).':'.$e->getLine(),$src,'']; continue; }
  try{ $b=$ast($new); }catch(Throwable $e){ continue; } if($a===$b) continue;
  $base??=$run($src); if($base===null) continue; $o2=$run($new); if($o2!==$base){ if($run($src)!==$base) continue; $x=explode("\n",$base); $y=explode("\n",(string)$o2); $k=0; while(isset($x[$k],$y[$k])&&$x[$k]===$y[$k]) $k++; $out[]=[$name,'RUN',$file,substr(($x[$k]??'END').' => '.($y[$k]??'END'),0,200),$src,$new]; }
 } }
echo "TRY shard $shard files $n fixers ".count($fixers)." findings ".count($out)."\n";
$g=[]; foreach($out as $o) $g[$o[1].' '.$o[0]][]=$o; ksort($g);
$dif=function($a,$b){ file_put_contents('/tmp/a',$a); file_put_contents('/tmp/b',$b); return array_slice(array_filter(explode("\n",(string)shell_exec('diff -U0 /tmp/a /tmp/b')),fn($l)=>preg_match('/^[-+](?![-+]{2} )/',$l)),0,6); };
foreach($g as $k=>$l){ usort($l,fn($x,$y)=>strlen($x[4])<=>strlen($y[4])); echo "TRY ## $k x".count($l)."\n"; foreach(array_slice($l,0,3) as $o){ echo 'TRY   '.preg_replace('~^.*?(Zend|tests|ext)/~','$1/',$o[2]).' '.str_replace("\n",' ',$o[3])."\n"; if($o[5]!=='') foreach($dif($o[4],$o[5]) as $d) echo 'TRY      '.substr($d,0,150)."\n"; } }
