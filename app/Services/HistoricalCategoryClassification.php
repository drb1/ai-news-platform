<?php

namespace App\Services;

use App\Billing\Entitlements;
use App\Editorial\{ArticleText,CategoryClassificationCodec,PublicFeed,NewsroomCounters};
use App\Models\{Article,Category,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Support\Str;
use RuntimeException;

final class HistoricalCategoryClassification
{
    private function site():Website {
        $site=app(CurrentSite::class)->get();
        if(config('remote.mode')||!$site->active||$site->remote_server_id)throw new RuntimeException('Active central publisher required.');
        return $site;
    }

    private function categories(array $slugs):array {
        if(!$slugs||count($slugs)>50||count(array_unique($slugs))!==count($slugs))throw new RuntimeException('Explicit unique category allowlist required.');
        $rows=Category::whereIn('slug',$slugs)->orderBy('id')->get(['id','slug','name_ne','name_en'])->toArray();
        if(count($rows)!==count($slugs))throw new RuntimeException('Unknown allowed category for publisher.');
        return $rows;
    }

    private function state(Article $a):array {
        return ['id'=>(int)$a->id,'source_hash'=>$a->sourceHash(),'revision'=>(int)$a->revision,'primary'=>$a->category_id===null?null:(int)$a->category_id,'additional'=>array_values(array_map('intval',$a->additional_category_ids??[])),'status'=>$a->status];
    }

    /** Freeze eligible IDs; prior applied results may be revisited only if explicitly flagged. */
    public function secondaryCandidates(array $sources,int $lastId):array {
        $site=$this->site();
        if(!$sources||$lastId<1)throw new RuntimeException('Explicit source categories and archive bound required.');
        $flagged=[];$excluded=[];
        foreach(DB::table('category_classification_groups')->where('website_id',$site->id)->whereIn('status',['started','uncertain','review','applied'])->cursor() as $row){
            $snapshot=json_decode($row->snapshot,true,512,JSON_THROW_ON_ERROR);
            $results=json_decode($row->results??'null',true,512,JSON_THROW_ON_ERROR)??[];
            foreach($snapshot['states'] as $state){
                $id=(int)$state['id'];
                if($row->status==='applied'&&empty($snapshot['secondary'])&&($results[$id]['requires_review']??false)===true)$flagged[$id]=true;
                else $excluded[$id]=true;
            }
        }
        $q=Article::where('id','<=',$lastId)->where('is_demo',false)->whereNotNull('legacy_id')->whereIn('category_id',$sources)
            ->whereIn('status',['published','draft','review','archived'])->whereRaw("LOWER(COALESCE(body, '')) NOT LIKE ?",['%lorem ipsum%']);
        $ids=[];
        foreach($q->orderBy('id')->get(['id','status']) as $a){
            $id=(int)$a->id;
            if(!isset($excluded[$id])&&($a->status!=='published'||isset($flagged[$id])))$ids[]=$id;
        }
        if(count($ids)>10000)throw new RuntimeException('Secondary selection exceeds 10000 articles.');
        return $ids;
    }

    public function prepare(array $slugs,int $limit,int $after,array $sourceIds=[],?int $lastId=null,bool $publishedOnly=false,?array $secondaryIds=null):array {
        $this->site();
        if($limit<1||$limit>10||$after<0)throw new RuntimeException('Group limit must be 1–10.');
        $categories=$this->categories($slugs);
        $q=Article::where('id','>',$after)->where('is_demo',false)->whereNotNull('legacy_id')->whereIn('status',$secondaryIds!==null?['published','draft','review','archived']:($publishedOnly?['published']:['published','draft','review']))
            ->whereRaw("LOWER(COALESCE(body, '')) NOT LIKE ?",['%lorem ipsum%']);
        if($secondaryIds!==null){if(!$sourceIds)throw new RuntimeException('Secondary source categories required.');$q->whereIntegerInRaw('id',$secondaryIds);}
        if($lastId!==null)$q->where('id','<=',$lastId);
        if($sourceIds)$q->whereIn('category_id',$sourceIds);
        $articles=[];$states=[];
        foreach($q->orderBy('id')->limit($limit)->get() as $a){
            $plain=ArticleText::plain($a->body,$a->body_format??'plain');
            $articles[]=['id'=>(int)$a->id,'title'=>$a->title,'body'=>mb_substr($plain,0,2500),'truncated'=>mb_strlen($plain)>2500];
            if($secondaryIds!==null)$articles[count($articles)-1]['has_video']=(bool)$a->youtube_id;
            $states[]=$this->state($a);
        }
        if(!$articles)return ['count'=>0,'next_after'=>$after];
        $request=CategoryClassificationCodec::request($articles,$categories,$secondaryIds!==null);
        return ['count'=>count($articles),'next_after'=>end($states)['id'],'input_bytes'=>strlen($request['input']),'categories'=>$categories,'states'=>$states,'request'=>$request];
    }

    public function classify(array $slugs,int $limit,int $after,array $sourceIds,int $maxInputBytes,?string $groupId=null,?int $lastId=null,?array $expectedStates=null,bool $publishedOnly=false,?array $secondaryIds=null):array {
        $site=$this->site();
        $lic=app(Entitlements::class)->requireAi('categorise');
        if($lic->ai_mode!=='gateway')throw new RuntimeException('Historical categorisation currently supports central gateway billing only.');
        if($maxInputBytes<1||$maxInputBytes>120000)throw new RuntimeException('Explicit input byte ceiling required.');
        $lock=Cache::lock('category-classification:'.$site->id,300);
        if(!$lock->get())throw new RuntimeException('Classification already running.');
        try{
            $group=$this->prepare($slugs,$limit,$after,$sourceIds,$lastId,$publishedOnly,$secondaryIds);
            if($expectedStates!==null&&($group['states']??[])!==$expectedStates)throw new RuntimeException('Article selection changed after reservation.');
            if(!$group['count'])return $group;
            if($group['input_bytes']>$maxInputBytes)throw new RuntimeException('Input exceeds explicit ceiling.');
            $id=$groupId??(string)Str::uuid();
            if(!Str::isUuid($id))throw new RuntimeException('Invalid group identifier.');
            // Persist before provider call. A failed/uncertain group must not be automatically replayed.
            $snapshot=['categories'=>$group['categories'],'states'=>$group['states']];
            if($secondaryIds!==null)$snapshot['secondary']=true;
            DB::transaction(function()use($site,$id,$snapshot){
                Website::lockForUpdate()->findOrFail($site->id);
                $prior=DB::table('category_classification_groups')->where('website_id',$site->id)->whereIn('status',['started','uncertain','review','applied'])->cursor();
                $ids=array_column($snapshot['states'],'id');
                foreach($prior as $row){
                    $old=json_decode($row->snapshot,true,512,JSON_THROW_ON_ERROR);
                    $overlap=array_intersect($ids,array_column($old['states'],'id'));
                    if(!$overlap)continue;
                    if(empty($snapshot['secondary'])||!empty($old['secondary'])||$row->status!=='applied')throw new RuntimeException('Group overlaps an existing classification. Inspect previous group before proceeding.');
                    $previous=json_decode($row->results??'null',true,512,JSON_THROW_ON_ERROR)??[];
                    foreach($overlap as $articleId)if(($previous[$articleId]['requires_review']??false)!==true)throw new RuntimeException('Secondary classification cannot repeat an accepted result.');

                }
                DB::table('category_classification_groups')->insert(['id'=>$id,'website_id'=>$site->id,'status'=>'started','snapshot'=>json_encode($snapshot,JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
            });
            try{
                $response=app(GlobalAi::class)->execute($site,'categorise',$group['request'],$id,$group['count'],true);
                $results=CategoryClassificationCodec::decode($response,array_column($group['states'],'id'),$slugs);
                $input=json_decode($group['request']['input'],true,512,JSON_THROW_ON_ERROR);
                $results=CategoryClassificationCodec::guard($results,$input['articles'],$slugs,$secondaryIds!==null);
                $usage=['model'=>$response['model']??null,'input_tokens'=>$response['usage']['input_tokens']??null,'output_tokens'=>$response['usage']['output_tokens']??null];
                DB::table('category_classification_groups')->where('id',$id)->where('website_id',$site->id)->update(['status'=>'review','results'=>json_encode($results,JSON_THROW_ON_ERROR),'usage'=>json_encode($usage,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
            }catch(\Throwable){
                DB::table('category_classification_groups')->where('id',$id)->where('website_id',$site->id)->update(['status'=>'uncertain','updated_at'=>now()]);
                throw new RuntimeException('Classification stopped. Inspect group '.$id.'; no automatic retry.');
            }
            return ['group'=>$id,'status'=>'review','count'=>$group['count'],'next_after'=>$group['next_after'],'usage'=>$usage,'results'=>$results];
        }finally{$lock->release();}
    }

    public function inspect(?string $id):array {
        $site=$this->site();
        $q=DB::table('category_classification_groups')->where('website_id',$site->id);
        if($id===null)return $q->orderByDesc('created_at')->limit(100)->get(['id','status','created_at','usage'])->toArray();
        $r=$q->where('id',$id)->first();
        if(!$r)throw new RuntimeException('Unknown group.');
        return ['group'=>$r->id,'status'=>$r->status,'snapshot'=>json_decode($r->snapshot,true),'results'=>json_decode($r->results??'null',true),'usage'=>json_decode($r->usage??'null',true)];
    }

    public function apply(string $id,bool $rollback=false):array {
        $site=$this->site();
        $out=DB::transaction(function()use($site,$id,$rollback){
            Website::lockForUpdate()->findOrFail($site->id);
            $row=DB::table('category_classification_groups')->where('website_id',$site->id)->where('id',$id)->lockForUpdate()->first();
            if(!$row||$row->status!==($rollback?'applied':'review'))throw new RuntimeException('Group is not in the required state.');
            $snapshot=json_decode($row->snapshot,true,512,JSON_THROW_ON_ERROR);
            $results=json_decode($row->results,true,512,JSON_THROW_ON_ERROR);
            if($rollback){
                $retirement=app(CategoryRetirement::class);
                $ids=array_column($snapshot['categories'],'id');
                foreach($snapshot['states'] as $old){
                    if(($results[$old['id']]['requires_review']??true)!==false)continue;
                    $ids=array_merge($ids,$old['primary']===null?[]:[$old['primary']],$old['additional']);
                }
                foreach(array_unique($ids) as $categoryId){
                    if($retirement->retired((int)$categoryId))throw new RuntimeException('Rollback requires a retired category; historical audit records remain available.');
                }
            }
            $cats=$this->categories(array_column($snapshot['categories'],'slug'));
            if($cats!==$snapshot['categories'])throw new RuntimeException('Approved taxonomy changed.');
            $map=array_column($cats,'id','slug');$changed=0;$skipped=0;
            foreach($snapshot['states'] as $old){
                $r=$results[$old['id']]??null;
                if(!$r||$r['requires_review']){$skipped++;continue;}
                $a=Article::lockForUpdate()->findOrFail($old['id']);
                if(!$rollback&&($a->is_demo||str_contains(mb_strtolower((string)$a->body),'lorem ipsum')))throw new RuntimeException('Demo or placeholder article cannot be classified: '.$a->id);
                $new=$old;$new['primary']=(int)$map[$r['primary']];$new['additional']=array_values(array_map(fn($s)=>(int)$map[$s],$r['additional']));
                $expected=$rollback?$new:$old;$target=$rollback?$old:$new;
                if($this->state($a)!==$expected)throw new RuntimeException('Article changed since classification: '.$a->id);
                $all=array_unique(array_merge($target['primary']===null?[]:[$target['primary']],$target['additional']));
                if(Category::whereIn('id',$all)->lockForUpdate()->get()->count()!==count($all))throw new RuntimeException('Target categories missing.');
                if($expected!==$target){
                    $a->category_id=$target['primary'];$a->additional_category_ids=$target['additional'];$a->save();
                    $changed++;
                }
            }
            DB::table('category_classification_groups')->where('id',$id)->where('website_id',$site->id)->update(['status'=>$rollback?'rolled_back':'applied','updated_at'=>now()]);
            return ['group'=>$id,'changed'=>$changed,'requires_review'=>$skipped,'status'=>$rollback?'rolled_back':'applied'];
        });
        PublicFeed::invalidate($site->id);NewsroomCounters::invalidate($site->id);
        return $out;
    }
}
