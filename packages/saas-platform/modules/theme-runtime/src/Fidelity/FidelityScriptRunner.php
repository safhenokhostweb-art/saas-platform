<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Fidelity;

/**
 * Builds the scoped custom-asset runtime script.
 *
 * Contract:
 * - window.TBFidelityRuntime.init(rootId) initializes/re-initializes a root
 * - window.TBFidelityRuntime.cleanup(rootId) cleans previous listeners/state
 * - custom script factory signature: function(document, __tbContainer, window) { ...; return cleanup? }
 * - legacy window.__tbRunCustomAsset(...) is preserved for compatibility/tests
 */
final class FidelityScriptRunner
{
    public static function runtimeBootstrapScript(): string
    {
        return <<<'JS'
(function(){
if(window.TBFidelityRuntime&&window.TBFidelityRuntime.__tbReady){return;}
var cleanups=(window.__tbCustomAssetCleanups=window.__tbCustomAssetCleanups||{});
var factories=(window.__tbFidelityFactories=window.__tbFidelityFactories||{});
var api=window.TBFidelityRuntime||{};
function safe(fn){if(typeof fn==="function"){try{fn();}catch(e){}}}
function cleanup(rootId){
  var prev=cleanups[rootId];
  if(typeof prev==="function"){safe(prev); delete cleanups[rootId];}
  var el=document.getElementById(rootId);
  if(el){
    safe(el.__tbCustomCleanup); safe(el.__mmCleanup);
    var first=el.firstElementChild;
    if(first){ safe(first.__mmCleanup); safe(first.__tbCleanup); }
  }
}
function makeClassList(mirrorEl,realEl){
  function both(method,args){
    var targets=[mirrorEl,realEl];
    var out;
    for(var i=0;i<targets.length;i++){
      var cl=targets[i]&&targets[i].classList;
      if(!cl||typeof cl[method]!=="function"){continue;}
      try{ out=cl[method].apply(cl,args); }catch(e){}
    }
    return out;
  }
  var list={
    add:function(){return both("add",arguments);},
    remove:function(){return both("remove",arguments);},
    toggle:function(){return both("toggle",arguments);},
    replace:function(){return both("replace",arguments);},
    contains:function(){return !!(mirrorEl&&mirrorEl.classList&&mirrorEl.classList.contains.apply(mirrorEl.classList,arguments))||!!(realEl&&realEl.classList&&realEl.classList.contains.apply(realEl.classList,arguments));},
    item:function(i){return mirrorEl&&mirrorEl.classList?mirrorEl.classList.item(i):null;},
    toString:function(){return mirrorEl&&mirrorEl.classList?String(mirrorEl.classList):"";}
  };
  try{ Object.defineProperty(list,"length",{get:function(){return mirrorEl&&mirrorEl.classList?mirrorEl.classList.length:0;}}); }catch(e){}
  return list;
}
function makeElementProxy(realEl,container){
  if(!realEl){return realEl;}
  var classList=makeClassList(container,realEl);
  return new Proxy(realEl,{
    get:function(target,prop){
      if(prop==="classList"){return classList;}
      if(prop==="setAttribute"){return function(name,value){try{target.setAttribute(name,value);}catch(e){} if(container&&container.setAttribute){try{container.setAttribute(name,value);}catch(e){}}};}
      if(prop==="removeAttribute"){return function(name){try{target.removeAttribute(name);}catch(e){} if(container&&container.removeAttribute){try{container.removeAttribute(name);}catch(e){}}};}
      if(prop==="addEventListener"||prop==="removeEventListener"){return function(){return target[prop].apply(target,arguments);};}
      if(prop==="querySelector"){return function(sel){try{var hit=container.querySelector(sel);if(hit){return hit;}}catch(e){} return target.querySelector(sel);};}
      if(prop==="querySelectorAll"){return function(sel){try{var res=container.querySelectorAll(sel);if(res&&res.length){return res;}}catch(e){} return target.querySelectorAll(sel);};}
      var v=target[prop];
      return typeof v==="function"?v.bind(target):v;
    },
    set:function(target,prop,value){
      if(prop==="className"){
        try{target.className=value;}catch(e){}
        if(container){try{container.className=value;}catch(e){}}
        return true;
      }
      target[prop]=value;
      return true;
    }
  });
}
function notify(listener,event){
  try{
    if(typeof listener==="function"){listener.call(document,event);}
    else if(listener&&typeof listener.handleEvent==="function"){listener.handleEvent(event);}
  }catch(e){ if(window.console&&console.error){ console.error("[TB Custom Asset]",e); } }
}
function scopedDoc(realDoc,realWin,container,docListeners,winListeners){
  var bodyProxy=null,rootProxy=null;
  function getBody(){ if(!bodyProxy){bodyProxy=makeElementProxy(realDoc.body,container);} return bodyProxy; }
  function getRoot(){ if(!rootProxy){rootProxy=makeElementProxy(realDoc.documentElement,container);} return rootProxy; }
  return new Proxy(realDoc,{
    get:function(target,prop){
      if(prop==="body"){return getBody();}
      if(prop==="documentElement"){return getRoot();}
      if(prop==="querySelector"){return function(sel){try{if(container.matches&&container.matches(sel)){return container;}}catch(e){} try{var hit=container.querySelector(sel);if(hit){return hit;}}catch(e){} return realDoc.querySelector(sel);};}
      if(prop==="querySelectorAll"){return function(sel){try{var res=container.querySelectorAll(sel);if(res&&res.length){return res;}}catch(e){} return realDoc.querySelectorAll(sel);};}
      if(prop==="getElementById"){return function(id){
        if(container.id===id){return container;}
        try{var hit=container.querySelector('[id="'+String(id).replace(/"/g,'\\"')+'"]');if(hit){return hit;}}catch(e){}
        return realDoc.getElementById(id);
      };}
      if(prop==="addEventListener"){return function(t,l,o){
        docListeners.push([t,l,o]);
        var delayed=(t==="DOMContentLoaded"&&realDoc.readyState!=="loading")||(t==="load"&&realDoc.readyState==="complete");
        if(delayed){
          var once=o&&typeof o==="object"&&o.once;
          var timer=setTimeout(function(){notify(l,new Event(t));},0);
          docListeners.push(["_timer",timer,null]);
          if(once){return;}
        }
        try{return realDoc.addEventListener(t,l,o);}catch(e){}
      };}
      if(prop==="removeEventListener"){return function(t,l,o){try{return realDoc.removeEventListener(t,l,o);}catch(e){}};}
      var v=target[prop];
      return typeof v==="function"?v.bind(target):v;
    }
  });
}
function scopedWin(realWin,realDoc,container,docListeners,winListeners,sdoc){
  return new Proxy(realWin,{
    get:function(target,prop){
      if(prop==="document"){return sdoc;}
      if(prop==="addEventListener"){return function(t,l,o){
        winListeners.push([t,l,o]);
        var delayed=(t==="DOMContentLoaded"&&realDoc.readyState!=="loading")||(t==="load"&&realDoc.readyState==="complete");
        if(delayed){
          var timer=setTimeout(function(){notify(l,new Event(t));},0);
          winListeners.push(["_timer",timer,null]);
          return;
        }
        try{return target.addEventListener(t,l,o);}catch(e){}
      };}
      if(prop==="removeEventListener"){return function(t,l,o){try{return target.removeEventListener(t,l,o);}catch(e){}};}
      var v=target[prop];
      if(prop==="localStorage"||prop==="sessionStorage"||(typeof prop==="string"&&/^[A-Z]/.test(prop))){return v;}
      return typeof v==="function"?v.bind(target):v;
    },
    set:function(target,prop,value){target[prop]=value;return true;}
  });
}
function run(rootId,factory){
  var container=document.getElementById(rootId);
  if(!container){return null;}
  cleanup(rootId);
  var docListeners=[]; var winListeners=[];
  var initialClassName=container.className;
  var realDoc=document; var realWin=window;
  var sdoc=scopedDoc(realDoc,realWin,container,docListeners,winListeners);
  var swin=scopedWin(realWin,realDoc,container,docListeners,winListeners,sdoc);
  var result=null;
  try{ result=factory(sdoc,container,swin);}catch(err){ if(window.console&&console.error){ console.error("[TB Custom Asset]",rootId,err);} }
  cleanups[rootId]=function(){
    try{ if(container.className!==initialClassName){container.className=initialClassName;} }catch(e){}
    if(typeof result==="function"){ safe(result); }
    else if(result && typeof result.cleanup==="function"){ safe(result.cleanup); }
    docListeners.forEach(function(e){
      if(e[0]==="_timer"){try{clearTimeout(e[1]);}catch(ex){return;}}
      try{ realDoc.removeEventListener(e[0],e[1],e[2]); }catch(ex){}
    });
    winListeners.forEach(function(e){
      if(e[0]==="_timer"){try{clearTimeout(e[1]);}catch(ex){return;}}
      try{ realWin.removeEventListener(e[0],e[1],e[2]); }catch(ex){}
    });
  };
  return result;
}
api.cleanup=cleanup;
api.run=run;
api.register=function(rootId,factory){ if(!rootId||typeof factory!=="function") return; factories[rootId]=factory; };
api.init=function(rootId){ var f=factories[rootId]; if(typeof f!=="function") return null; return run(rootId,f); };
api.__tbReady=true;
window.TBFidelityRuntime=api;
window.__tbCleanupCustomAsset=cleanup;
window.__tbRunCustomAsset=run;
})();
JS;
    }

    public static function render(string $rootId, string $customJs, bool $emitBootstrap): string
    {
        $runtime = '';
        if ($emitBootstrap) {
            $runtime = '<script data-tb-custom-asset-runtime="1">' . self::runtimeBootstrapScript() . '</script>';
        }
        $rootJson = json_encode($rootId, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $factory = 'function(document,__tbContainer,window){' . "\n" . $customJs . "\n" . '}';
        $runner = '(function(){'
            . 'var rootId=' . $rootJson . ';'
            . 'var factory=' . $factory . ';'
            . 'var start=function(){'
            . '  if(window.TBFidelityRuntime&&typeof window.TBFidelityRuntime.register==="function"){'
            . '    window.TBFidelityRuntime.register(rootId,factory);'
            . '    window.TBFidelityRuntime.init(rootId);'
            . '    return;'
            . '  }'
            . '  if(typeof window.__tbRunCustomAsset==="function"){ window.__tbRunCustomAsset(' . $rootJson . ',factory); }'
            . '};'
            . 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",start,{once:true});}else{start();}'
            . '})();';

        return $runtime
            . '<script data-tb-custom-js="' . htmlspecialchars($rootId, ENT_QUOTES, 'UTF-8') . '">' . $runner . '</script>';
    }
}
