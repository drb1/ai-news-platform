<?php
namespace App\Http\Controllers;
use App\Models\{Article,Category};use Illuminate\Support\Facades\Storage;
class NewsController {
 private function getPublic(Article $article): Article{return Article::visible()->with(['category','user','outputs'])->findOrFail($article->id);}
 public function home(){return view('home',['articles'=>Article::visible()->with(['category','user'])->orderByDesc('featured')->orderByDesc('published_at')->paginate(12),'category'=>null]);}
 public function search(\Illuminate\Http\Request $r){$d=$r->validate(['q'=>'required|string|max:100']);$q=trim($d['q']);return view('home',['articles'=>Article::visible()->where('title','like','%'.$q.'%')->with(['category','user'])->latest('published_at')->paginate(12)->withQueryString(),'category'=>null,'search'=>$q]);}
 public function category(Category $category){abort_if(str_starts_with($category->slug,'demo-')&&!\App\Editorial\DemoNews::allowed(),404);return view('home',['articles'=>$category->articles()->visible()->with(['category','user'])->latest('published_at')->paginate(12),'category'=>$category]);}
 public function show(Article $article){$article=$this->getPublic($article);return view('article',['article'=>$article,'english'=>false,'translation'=>$article->approved('translation')]);}
 public function english(Article $article){$article=$this->getPublic($article);$translation=$article->approved('translation');abort_unless($translation,404);return view('article',['article'=>$article,'english'=>true,'translation'=>$translation]);}
 public function image(Article $article){$article=$this->getPublic($article);$path=$article->image_path;abort_unless($path&&Storage::disk('local')->exists($path),404);return response()->file(Storage::disk('local')->path($path),['Cache-Control'=>'private, no-cache','X-Content-Type-Options'=>'nosniff']);}
 public function audio(Article $article){$article=$this->getPublic($article);$output=$article->approved('audio');abort_unless($output,404);$path=$output->payload['path'];abort_unless(Storage::disk('local')->exists($path),404);return response()->file(Storage::disk('local')->path($path),['Content-Type'=>'audio/mpeg','Cache-Control'=>'private, no-cache']);}
 public function legacy(int $legacy){$article=Article::visible()->where('legacy_id',$legacy)->firstOrFail();return redirect()->route('article',$article->slug,301);}
}
