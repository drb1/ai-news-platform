(()=> {
 const frame=document.querySelector('[data-hero-video]'),iframe=frame?.querySelector('iframe'),controls=frame?.querySelector('.hero-overlay-controls');
 if(!iframe||!controls)return;
 const sound=controls.querySelector('.hero-sound'),play=controls.querySelector('.hero-play'),status=frame.querySelector('.hero-video-status');
 let player,ready=false,visible=false,started=false,shortPlaying=false,userPaused=matchMedia('(prefers-reduced-motion: reduce)').matches;
 const report=message=>{status.textContent=message;status.hidden=!message};
 const updateSound=()=>{if(!ready)return;const muted=player.isMuted();sound.setAttribute('aria-pressed',String(!muted));sound.setAttribute('aria-label',muted?'Unmute video':'Mute video');sound.title=muted?'Unmute video':'Mute video';sound.querySelector('.icon-muted').hidden=!muted;sound.querySelector('.icon-audible').hidden=muted};
 const updatePlay=()=>{if(!ready)return;const playing=player.getPlayerState()===1||player.getPlayerState()===3;play.setAttribute('aria-label',playing?'Pause video':'Play video');play.title=playing?'Pause video':'Play video';play.querySelector('.icon-play').hidden=playing;play.querySelector('.icon-pause').hidden=!playing};
 const sync=()=>{if(!ready)return;if(!visible||document.hidden||shortPlaying)player.pauseVideo();else if(!userPaused){player.playVideo()}};
 const initialize=()=>{if(started)return;started=true;const url=new URL(iframe.dataset.videoSrc);url.searchParams.set('origin',location.origin);iframe.src=url.toString();
  const build=()=>{player=new YT.Player(iframe,{events:{onReady:e=>{player=e.target;ready=true;player.mute();controls.hidden=false;report('');updateSound();updatePlay();sync()},onStateChange:()=>{updatePlay();updateSound()},onAutoplayBlocked:()=>{userPaused=true;updatePlay()},onError:()=>report('Video unavailable. Please try again later.')}})};
  if(window.YT&&typeof YT.Player==='function'){build();return}
  const previous=window.onYouTubeIframeAPIReady;window.onYouTubeIframeAPIReady=()=>{if(typeof previous==='function')previous();build()};
  const script=document.createElement('script');script.src='https://www.youtube.com/iframe_api';script.async=true;script.onerror=()=>report('Video controls could not load.');document.head.appendChild(script);
 };
 sound.addEventListener('click',()=>{if(!ready)return;if(player.isMuted()){player.unMute();player.setVolume(100)}else player.mute();updateSound()});
 play.addEventListener('click',()=>{if(!ready)return;const playing=[1,3].includes(player.getPlayerState());if(!playing){shortPlaying=false;document.dispatchEvent(new Event('hero-video-play'));}userPaused=playing;if(playing)player.pauseVideo();else player.playVideo();updatePlay()});
 document.addEventListener('short-video-play',()=>{shortPlaying=true;sync()});
 document.addEventListener('short-video-stop',()=>{shortPlaying=false;sync()});
 document.addEventListener('visibilitychange',sync);
 if('IntersectionObserver'in window)new IntersectionObserver(entries=>{visible=entries[0].isIntersecting;if(visible)initialize();sync()},{threshold:.5}).observe(frame);else{visible=true;initialize()}
})();