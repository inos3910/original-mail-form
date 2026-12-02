<?php
// AJAXの認証・検索範囲を独立したスタブで検証する。
define('ABSPATH', __DIR__);
class Result extends Exception { public function __construct(public $data,public $status=200){parent::__construct();} }
function check_ajax_referer($action,$key){if(empty($GLOBALS['nonce']))throw new Result([],403);}
function current_user_can($cap,$id=null){return $id===null?$GLOBALS['cap']:in_array($id,$GLOBALS['editable'],true);}
function wp_send_json_error($data,$status){throw new Result($data,$status);}
function wp_send_json_success($data){throw new Result($data);}
function sanitize_text_field($v){return strip_tags($v);}
function wp_unslash($v){return $v;}
function get_posts($args){$GLOBALS['args']=$args;return [(object)['ID'=>1,'post_type'=>'page','post_status'=>'publish'],(object)['ID'=>2,'post_type'=>'post','post_status'=>'draft']];}
function get_the_title($p){return 'テスト'.$p->ID;}
function get_page_uri($p){return 'contact/confirm';}
function get_post_status_object($status){return (object)['label'=>'公開済み'];}
function get_post_types($args=[]){return $GLOBALS['types'];}
function apply_filters($tag,$value){return isset($GLOBALS['filter'])?($GLOBALS['filter'])($value):$value;}
function get_post_type_object($t){return (object)['labels'=>(object)['singular_name'=>'LP']];}
$GLOBALS['types']=['post'=>'post','page'=>'page','attachment'=>'attachment','original_mail_forms'=>'original_mail_forms','omf_db_x'=>'omf_db_x','naniwa_lp'=>'naniwa_lp'];
require __DIR__ . '/../classes/class-config.php';
require __DIR__ . '/../classes/class-embed-context.php';
require __DIR__ . '/../classes/class-post-picker.php';
function run($q,$nonce=true,$cap=true){$_GET=['q'=>$q];$GLOBALS['nonce']=$nonce;$GLOBALS['cap']=$cap;$GLOBALS['editable']=[1];try{Sharesl\Original\MailForm\OMF_Post_Picker::search();}catch(Result $r){return $r;}}
function check($ok,$label){if(!$ok)throw new Exception($label);echo "PASS: $label\n";}
check(run('test',false)->status===403,'nonceなしを拒否');
check(run('test',true,false)->status===403,'編集権限なしを拒否');
check(run(['test'])->status===400,'配列入力を拒否');
check(run('')->data===[],'空検索を拒否');
$r=run('テスト');check(count($r->data)===1&&$r->data[0]['id']===1,'編集できない投稿を候補に含めない');
check($r->data[0]['path']==='contact/confirm'&&$r->data[0]['status']==='公開済み','階層パスと公開状態を候補に返す');
check($GLOBALS['args']['post_type']===['post','page','naniwa_lp']&&$GLOBALS['args']['search_columns']===['post_title'],'検索対象を投稿・固定ページのタイトルに限定');
run('42');check($GLOBALS['args']['p']===42&&!isset($GLOBALS['args']['s']),'数字はIDで検索');
check(Sharesl\Original\MailForm\OMF_Embed_Context::post_types()===['post','page','naniwa_lp'],'設置対象は公開タイプから添付・OMF自身・保存データを除く');
$GLOBALS['filter']=fn($t)=>array_values(array_diff($t,['naniwa_lp']));
check(Sharesl\Original\MailForm\OMF_Embed_Context::post_types()===['post','page'],'フィルターで設置対象を減らせる');
run('テスト');check($GLOBALS['args']['post_type']===['post','page'],'ページ検索もフィルターに従う');
$GLOBALS['filter']=fn($t)=>[...$t,'extra_type'];
check(in_array('extra_type',Sharesl\Original\MailForm\OMF_Embed_Context::post_types(),true),'フィルターで設置対象を増やせる');
unset($GLOBALS['filter']);
function absint($v){return abs((int)$v);}
function get_post($id){return (object)['ID'=>$id,'post_type'=>'naniwa_lp'];}
function get_post_meta($id,$key,$single){return '5';}
$_GET=['post'=>9];$GLOBALS['cap']=true;$GLOBALS['editable']=[9,5];
check(Sharesl\Original\MailForm\OMF_Post_Picker::selected_titles()===['5'=>'テスト5'],'選択済みタイトルに独自投稿タイプも表示');
