<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use JsonScraper\Mcp\{VideoFrames,Factory};
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function invalid(Closure $fn,string $label):void {try{$fn();}catch(InvalidArgumentException){check(true,$label);return;}throw new RuntimeException($label);}
$fixture=tempnam(sys_get_temp_dir(),'frames-test-');
$process=proc_open(['/usr/bin/ffmpeg','-y','-v','error','-f','lavfi','-i','color=red:s=160x240:r=10:d=1','-f','lavfi','-i','color=blue:s=160x240:r=10:d=1','-f','lavfi','-i','color=white:s=160x240:r=10:d=1','-filter_complex','[0:v][1:v][2:v]concat=n=3:v=1:a=0','-c:v','libx264','-threads','1','-pix_fmt','yuv420p','-f','mp4',$fixture],[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>STDERR],$pipes);
check(proc_close($process)===0,'generate real three-scene video');
try{
 $url='https://video.cdninstagram.com/test.mp4?signature=original';$calls=[];
 $lookup=static function($tool,$args)use(&$calls,$url){$calls[]=[$tool,$args];return ['structuredContent'=>['status'=>'ok','items'=>[['video_versions'=>[['url'=>$url]]]]]];};
 $service=new VideoFrames(static function($source,$path)use($fixture,$url){check($source===$url,'preserve signed CDN URL');copy($fixture,$path);});
 $before=glob(sys_get_temp_dir().'/jsonscraper-frames-*');
 $result=$service->run('instagram',['media_code'=>'AbC_123','frame_count'=>3],$lookup);
 $images=array_values(array_filter($result['content'],static fn($b)=>$b['type']==='image'));
 check(count($images)===3&&count(array_unique(array_column($images,'data')))===3,'uniform selection returns distinct real JPEG image blocks');
 foreach($images as $image){$bytes=base64_decode($image['data'],true);$info=getimagesizefromstring($bytes);check($image['mimeType']==='image/jpeg'&&$info[0]===160&&$info[1]===240,'valid JPEG bytes preserve vertical aspect ratio');}
 check($calls===[['instagram_v1_media_by_code',['code'=>'AbC_123']]],'one Instagram lookup');
 $result=$service->run('tiktok',['video_id'=>'12345','timestamps'=>[0.2,1.2,2.2]],static function($tool,$args)use($url){check($tool==='tiktok_get_video_by_id'&&$args===['video_id'=>'12345'],'TikTok ID routing');return ['structuredContent'=>['data'=>['video'=>['play_addr'=>['url_list'=>[$url]]]]]];});
 check($result['structuredContent']['frames'][2]['timestamp_seconds']===2.2,'explicit timestamps retained');
 $result=$service->run('instagram',['url'=>'https://www.instagram.com/reel/AbC/','frame_count'=>3,'detect_scene_changes'=>true],$lookup);
 check($result['structuredContent']['selection_mode']==='scene_changes'&&$result['structuredContent']['frame_count']===3,'scene detection returns first frame and both scene cuts');
 check(abs($result['structuredContent']['frames'][1]['timestamp_seconds']-1)<0.11&&abs($result['structuredContent']['frames'][2]['timestamp_seconds']-2)<0.11,'scene changes detected at actual cut times');
 $failure=['isError'=>true,'structuredContent'=>['status'=>'fail','message'=>'quota exhausted'],'content'=>[['type'=>'text','text'=>'quota exhausted']]];
 check($service->run('instagram',['media_code'=>'AbC'],static fn()=>$failure)===$failure,'API quota errors preserved without download');
 foreach([['frame_count'=>13],['timestamps'=>[-1]],['timestamps'=>[INF]],['timestamps'=>[0],'detect_scene_changes'=>true],['timestamps'=>[0],'frame_count'=>1],['detect_scene_changes'=>'true'],['url'=>'https://127.0.0.1/x']] as $args){invalid(fn()=>$service->run('instagram',$args+['media_code'=>'AbC'],$lookup),'reject invalid input before API lookup');}
 invalid(fn()=>$service->run('instagram',['media_code'=>'AbC','timestamps'=>[4]],$lookup),'reject timestamps outside actual duration');
 check(glob(sys_get_temp_dir().'/jsonscraper-frames-*')===$before,'temporary files removed on success and failure');
 foreach(['http://video.cdninstagram.com/x','https://cdninstagram.com.evil.test/x','https://localhost/x','https://127.0.0.1/x','https://user:pass@video.cdninstagram.com/x','https://video.cdninstagram.com:444/x'] as $bad)check(!VideoFrames::allowedUrl($bad),'reject unsafe download URL');
 check(VideoFrames::findVideo(['items'=>[['carousel_media'=>[['video_url'=>$url]]]]])===null,'do not silently select carousel media');
 $downloads=0;$broken=new VideoFrames(static function($url,$path)use(&$downloads){$downloads++;file_put_contents($path,'not a video');});
 try{$broken->run('instagram',['media_code'=>'AbC'],$lookup);throw new LogicException('Expected decoder failure');}catch(RuntimeException $e){check(!($e instanceof LogicException),'invalid video fails safely');}
 check(glob(sys_get_temp_dir().'/jsonscraper-frames-*')===$before,'temporary files removed after decoder failure');
 $protocol=Factory::protocol(static fn()=>['status'=>'ok']);
 foreach(['instagram','tiktok'] as $product){
  $credential=json_encode([$product=>'test-license']);
  $list=$protocol->dispatch(['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/list'],$credential);
  $names=array_column($list['result']['tools'],'name');
  check(in_array($product.'_extract_video_frames',$names,true)&&!in_array(($product==='instagram'?'tiktok':'instagram').'_extract_video_frames',$names,true),'catalog respects licensed product');
  $denied=$protocol->dispatch(['jsonrpc'=>'2.0','id'=>2,'method'=>'tools/call','params'=>['name'=>$product.'_extract_video_frames','arguments'=>[]]],'{}');
  check($denied['result']['isError']&&isset($denied['result']['_meta']['mcp/www_authenticate']),'extraction requires product authorization');
  $bad=$protocol->dispatch(['jsonrpc'=>'2.0','id'=>3,'method'=>'tools/call','params'=>['name'=>$product.'_extract_video_frames','arguments'=>['frame_count'=>99]]],$credential);
  check(($bad['error']['code']??null)===-32602,'protocol validates extraction parameters');
 }
}finally{unlink($fixture);}
