<?php
namespace Tests\Feature;
use App\Editorial\ArticleText;
use Tests\TestCase;
class ReadingTimeTest extends TestCase{
 public function test_unicode_reading_estimates_and_html_exclusion():void{
  $this->assertSame(1,ArticleText::readingMinutes(''));
  $this->assertSame(1,ArticleText::readingMinutes(str_repeat('समाचार ',200)));
  $this->assertSame(2,ArticleText::readingMinutes(str_repeat('समाचार ',201)));
  $this->assertSame(3,ArticleText::readingMinutes('<p>'.str_repeat('News ',401).'</p>','html'));
  $this->assertSame(1,ArticleText::readingMinutes('<p>'.str_repeat('News ',200).'</p><script>'.str_repeat('hidden ',300).'</script>','html'));
 }
}