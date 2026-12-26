<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Fidelity;

/**
 * Builds the scoped custom-asset runtime script.
 *
 * Contract:
 * - window.TBFidelityRuntime.init(rootId) initializes/re-initializes a root
 * - window.TBFidelityRuntime.cleanup(rootId) cleans previous listeners/state
 * - custom script factory signature remains: function(document, __tbContainer) { ...; return cleanup? }
 * - legacy window.__tbRunCustomAsset(...) is preserved for compatibility/tests
 */
final class FidelityScriptRunner
{
    public static function runtimeBootstrapScript(): string
    {
        return '(function(){'
            . 'if(window.TBFidelityRuntime&&window.TBFidelityRuntime.__tbReady){return;}'
            . 'var cleanups=(window.__tbCustomAssetCleanups=window.__tbCustomAssetCleanups||{});'
            . 'var factories=(window.__tbFidelityFactories=window.__tbFidelityFactories||{});'
            . 'var api=window.TBFidelityRuntime||{};'
            . 'function safe(fn){if(typeof fn==="function"){try{fn();}catch(e){}}}'
            . 'function cleanup(rootId){'
            . '  var prev=cleanups[rootId];'
            . '  if(typeof prev==="function"){safe(prev); delete cleanups[rootId];}'
            . '  var el=document.getElementById(rootId);'
            . '  if(el){'
            . '    safe(el.__tbCustomCleanup); safe(el.__mmCleanup);'
            . '    var first=el.firstElementChild;'
            . '    if(first){ safe(first.__mmCleanup); safe(first.__tbCleanup); }'
            . '  }'
            . '}'
            . 'function scopedDoc(realDoc,realWin,container,docListeners){'
            . '  return new Proxy(realDoc,{get:function(target,prop){'
            . '    if(prop==="querySelector"){return function(sel){if(container.matches&&container.matches(sel)){return container;}return container.querySelector(sel)||realDoc.querySelector(sel);};}'
            . '    if(prop==="querySelectorAll"){return function(sel){var res=container.querySelectorAll(sel);return (res&&res.length)?res:realDoc.querySelectorAll(sel);};}'
            . '    if(prop==="getElementById"){return function(id){if(container.id===id){return container;}var esc=(realWin.CSS&&realWin.CSS.escape)?realWin.CSS.escape(id):id.replace(/([^\\\\w-])/g,"\\\\$1");return container.querySelector("#"+esc)||realDoc.getElementById(id);};}'
            . '    if(prop==="addEventListener"){return function(t,l,o){if(t==="DOMContentLoaded"&&realDoc.readyState!=="loading"){if(typeof l==="function"){setTimeout(function(){try{l(new Event("DOMContentLoaded"));}catch(ex){}},0);}return;}docListeners.push([t,l,o]);return realDoc.addEventListener(t,l,o);};}'
            . '    if(prop==="removeEventListener"){return function(t,l,o){return realDoc.removeEventListener(t,l,o);};}'
            . '    var v=target[prop];return typeof v==="function"?v.bind(target):v;'
            . '  }});'
            . '}'
            . 'function run(rootId,factory){'
            . '  var container=document.getElementById(rootId);'
            . '  if(!container){return null;}'
            . '  cleanup(rootId);'
            . '  var docListeners=[];'
            . '  var realDoc=document; var realWin=window;'
            . '  var sdoc=scopedDoc(realDoc,realWin,container,docListeners);'
            . '  var result=null;'
            . '  try{ result=factory(sdoc,container);}catch(err){ if(window.console&&console.error){ console.error("[TB Custom Asset]",rootId,err);} }'
            . '  cleanups[rootId]=function(){'
            . '    if(typeof result==="function"){ safe(result); }'
            . '    else if(result && typeof result.cleanup==="function"){ safe(result.cleanup); }'
            . '    docListeners.forEach(function(e){ try{ realDoc.removeEventListener(e[0],e[1],e[2]); }catch(ex){} });'
            . '  };'
            . '  return result;'
            . '}'
            . 'api.cleanup=cleanup;'
            . 'api.run=run;'
            . 'api.register=function(rootId,factory){ if(!rootId||typeof factory!=="function") return; factories[rootId]=factory; };'
            . 'api.init=function(rootId){ var f=factories[rootId]; if(typeof f!=="function") return null; return run(rootId,f); };'
            . 'api.__tbReady=true;'
            . 'window.TBFidelityRuntime=api;'
            . 'window.__tbCleanupCustomAsset=cleanup;'
            . 'window.__tbRunCustomAsset=run;'
            . '})();';
    }

    public static function render(string $rootId, string $customJs, bool $emitBootstrap): string
    {
        $runtime = '';
        if ($emitBootstrap) {
            $runtime = '<script data-tb-custom-asset-runtime="1">' . self::runtimeBootstrapScript() . '</script>';
        }
        $rootJson = json_encode($rootId, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $factory = 'function(document,__tbContainer){' . "\n" . $customJs . "\n" . '}';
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
