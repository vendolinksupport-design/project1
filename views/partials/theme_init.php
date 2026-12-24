<?php
/**
 * Zero-flash theme & JetBrains Mono initializer (included inside <head>).
 */
?>
<script>
(function(){
    var root=document.documentElement;
    var pathname=window.location.pathname||'';
    var isAuthRoute=/(?:^|\/)auth\//.test(pathname);
    try{
        var t=isAuthRoute?'dark':localStorage.getItem('vl_theme');
        if(t!=='light'&&t!=='dark'){t='dark';}
        root.setAttribute('data-theme',t);
        root.style.colorScheme=t;
    }catch(e){
        root.setAttribute('data-theme','dark');
    }
    try{
        var search=window.location.search||'';
        var forceSplash=/(?:\?|&)splash=1(?:&|$)/.test(search);
        var forceSkeleton=/(?:\?|&)skeleton=1(?:&|$)/.test(search);
        var reduceMotion=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var skip=sessionStorage.getItem('vl_skip_entry_loader')==='1';
        var isPullRefresh=sessionStorage.getItem('vl_pull_refreshing')==='1';
        var skelPending=(!isAuthRoute&&sessionStorage.getItem('vl_skeleton_pending')==='1');
        var pendingEntry=(!isAuthRoute&&sessionStorage.getItem('vl_entry_pending')==='1');
        var firstVisit=!sessionStorage.getItem('vl_site_entered');

        if(skip&&!forceSplash){
            sessionStorage.removeItem('vl_skip_entry_loader');
            sessionStorage.setItem('vl_site_entered','1');
            root.setAttribute('data-vl-autorefresh','1');
            if(!isPullRefresh&&!forceSkeleton){
                sessionStorage.removeItem('vl_skeleton_pending');
                return;
            }
        }

        if(!reduceMotion&&(forceSplash||pendingEntry||(firstVisit&&!skip))){
            window.__vlLoaderStart=Date.now();
            root.setAttribute('data-vl-loading','1');
            setTimeout(function(){root.removeAttribute('data-vl-loading');},3200);
        }else if(reduceMotion){
            sessionStorage.setItem('vl_site_entered','1');
            sessionStorage.removeItem('vl_entry_pending');
        }

        if(!isAuthRoute&&(forceSkeleton||skelPending||isPullRefresh||(!reduceMotion&&pendingEntry))){
            window.__vlSkeletonStart=Date.now();
            root.setAttribute('data-vl-skeleton','1');
            if(pendingEntry||isPullRefresh||forceSkeleton){
                root.setAttribute('data-vl-skeleton-min',(isPullRefresh||forceSkeleton)?'520':'550');
            }
            setTimeout(function(){root.removeAttribute('data-vl-skeleton');},3400);
        }else{
            sessionStorage.removeItem('vl_skeleton_pending');
            sessionStorage.removeItem('vl_pull_refreshing');
        }
    }catch(e){}
})();
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
