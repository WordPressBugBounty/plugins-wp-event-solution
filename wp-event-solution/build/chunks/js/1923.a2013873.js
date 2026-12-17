"use strict";(Array.isArray(globalThis.webpackChunkwp_event_solution)?globalThis.webpackChunkwp_event_solution:globalThis.webpackChunkwp_event_solution=[]).push([[1923],{81167(e,t,n){var o=n(51609),a=n(27723),l=n(82654),i=n(50400);n.d(t,["D",0,({onDetails:e})=>(0,o.createElement)(l.A,{type:"error",showIcon:!0,message:(0,a.__)("Your last import stopped.","wp-event-solution"),action:(0,o.createElement)(i.A,{size:"small",onClick:e},(0,a.__)("See details","wp-event-solution"))}),"q",0,()=>(0,o.createElement)(l.A,{type:"warning",showIcon:!0,message:(0,a.__)("Another import is running on this site. Wait for it to finish, then try again.","wp-event-solution")})])},38349(e,t,n){n.d(t,{A:()=>l});var o=n(51609),a=n(52444);function l({items:e}){return(0,o.createElement)(a.AP,null,e.map((e,t)=>(0,o.createElement)("li",{key:t},(0,o.createElement)("span",null,e))))}},98672(e,t,n){n.d(t,{A:()=>r});var o=n(51609),a=n(86087);const l=["#26ccff","#a25afd","#ff5e7e","#88ff5a","#fcff42","#ffa62d","#ff36ff"],i={position:"fixed",inset:0,width:"100%",height:"100%",pointerEvents:"none",zIndex:100010},s=(e,t)=>{const n=parseInt(e.slice(1),16),o=e=>Math.round(e*(1-t));return`rgb(${o(n>>16&255)}, ${o(n>>8&255)}, ${o(255&n)})`};function r({duration:e=2500}){const t=(0,a.useRef)(null),n=(0,a.useRef)(null);return(0,a.useEffect)(()=>{const o=t.current?.getContext("2d"),a=n.current?.getContext("2d");if(!o||!a||window.matchMedia?.("(prefers-reduced-motion: reduce)").matches)return;const i=[o,a],r=window.devicePixelRatio||1,p=()=>{i.forEach(e=>{e.canvas.width=window.innerWidth*r,e.canvas.height=window.innerHeight*r,e.setTransform(r,0,0,r,0,0)})};p(),window.addEventListener("resize",p);const u=[],c=e=>{const t=((e?120:60)+(27.5-55*Math.random()))*(Math.PI/180),n=55*(.45+.75*Math.random()),o=Math.random()<.3,a=o?11+8*Math.random():6+6*Math.random();u.push({x:e?window.innerWidth:0,y:.55*window.innerHeight,vx:Math.cos(t)*n,vy:-Math.sin(t)*n,w:a,h:a*(.4+.5*Math.random()),color:l[Math.random()*l.length|0],angle:Math.random()*Math.PI*2,spin:.2*(Math.random()-.5),tumbleX:Math.random()*Math.PI*2,tumbleY:Math.random()*Math.PI*2,tumbleXSpeed:.05+.2*Math.random(),tumbleYSpeed:.02+.1*Math.random(),drag:.9+.04*Math.random(),age:0,life:180+90*Math.random(),round:Math.random()>.78,soft:o})};let d=0,m=performance.now();const h=m,g=t=>{const n=Math.min((t-m)/(1e3/60),3);if(m=t,t-h<e)for(let e=0;e<Math.max(1,Math.round(2*n));e++)c(!1),c(!0);i.forEach(e=>e.clearRect(0,0,window.innerWidth,window.innerHeight));for(let e=u.length-1;e>=0;e--){const t=u[e];if(!t)continue;if(t.age+=n,t.age>=t.life){u.splice(e,1);continue}t.tumbleX+=t.tumbleXSpeed*n,t.tumbleY+=t.tumbleYSpeed*n,t.angle+=t.spin*n;const l=Math.cos(t.tumbleX),i=Math.cos(t.tumbleY),r=Math.abs(l*i),p=Math.pow(t.drag-.03*r,n);t.vy=(t.vy+.32*n)*p,t.vx=(t.vx+.55*Math.sin(2*t.tumbleX)*r*n)*p,t.x+=t.vx*n,t.y+=t.vy*n;const c=.7*t.life,d=t.age>c?1-(t.age-c)/(t.life-c):1,m=t.soft?a:o;m.globalAlpha=Math.max(0,d)*(t.soft?.65:1),m.fillStyle=s(t.color,l*i<0?.35:.25*(1-r)),m.save(),m.translate(t.x,t.y),m.rotate(t.angle),m.scale(Math.max(.1,Math.abs(i)),Math.max(.08,Math.abs(l))),t.round?(m.beginPath(),m.ellipse(0,0,t.w/2,t.w/2,0,0,2*Math.PI),m.fill()):m.fillRect(-t.w/2,-t.h/2,t.w,t.h),m.restore()}(t-h<e||u.length)&&(d=requestAnimationFrame(g))};return d=requestAnimationFrame(g),()=>{cancelAnimationFrame(d),window.removeEventListener("resize",p)}},[e]),(0,o.createElement)(o.Fragment,null,(0,o.createElement)("canvas",{ref:t,"aria-hidden":"true",style:i}),(0,o.createElement)("canvas",{ref:n,"aria-hidden":"true",style:{...i,filter:"blur(2px)"}}))}},26952(e,t,n){n.d(t,{A:()=>h});var o=n(51609),a=n(86087),l=n(27723),i=n(82654),s=n(50400),r=n(38181),p=n(19549),u=n(48244),c=n(52444),d=n(38349);const m=e=>e?(0,l.sprintf)((0,l._n)("%d page","%d pages",e,"wp-event-solution"),e):"";function h({template:e,onConfirm:t,onClose:n}){const[h,g]=(0,a.useState)(!1),[w,v]=(0,a.useState)(!1),{check:_,names:f,adds:y}=e,E=e=>{var t;return null!==(t=f[e])&&void 0!==t?t:e},b=e=>_.plugins.filter(t=>t.action===e).map(e=>E(e.slug)),x=b("install"),k=b("activate"),A=[/* translators: %s: plugin names, for example "Elementor, MetForm" */
x.length?(0,l.sprintf)((0,l.__)("Install %s","wp-event-solution"),x.join(", ")):"",/* translators: %s: plugin names, for example "Elementor, MetForm" */
k.length?(0,l.sprintf)((0,l.__)("Activate %s","wp-event-solution"),k.join(", ")):""].filter(Boolean),C=_.plugins.filter(e=>"install"!==e.action&&"activate"!==e.action).map(e=>E(e.slug)),S=y?[m(y.pages),(T=y.posts,T?(0,l.sprintf)((0,l._n)("%d post","%d posts",T,"wp-event-solution"),T):"")].filter(Boolean):[];var T;const I=_.site_content||{},P=[m(I.pages)].filter(Boolean);return(0,o.createElement)(p.A,{open:!0,centered:!0,width:600,maskClosable:!w,onCancel:()=>!w&&n(),title:(0,l.sprintf)(/* translators: %s: template name */ /* translators: %s: template name */
(0,l.__)("Import %s","wp-event-solution"),e.name),footer:(0,o.createElement)(o.Fragment,null,(0,o.createElement)(s.A,{onClick:n,disabled:w},(0,l.__)("Cancel","wp-event-solution")),(0,o.createElement)(s.A,{type:"primary",onClick:async()=>{v(!0),await t()||v(!1)},loading:w,disabled:!h||!_.ok},(0,l.__)("Import this design","wp-event-solution")))},(0,o.createElement)(c.cw,null,(0,o.createElement)(c.QX,null,e.description),(0,o.createElement)("img",{src:e.preview_image,alt:"",style:{maxHeight:120,width:"100%",objectFit:"cover",objectPosition:"top",borderRadius:6}}),!_.ok&&(0,o.createElement)(i.A,{type:"warning",showIcon:!0,message:(0,l.__)("Needs attention","wp-event-solution"),description:(0,o.createElement)(d.A,{items:_.reasons.map(e=>(0,u.u)(e,f))})}),(0,o.createElement)(i.A,{type:"warning",showIcon:!0,message:(0,l.__)("Back up your site first","wp-event-solution"),description:(0,l.__)("This import changes your theme, home page and menus. Take a full backup before you start, so you can go back to exactly where you are now if you need to.","wp-event-solution")}),(0,o.createElement)("div",null,(0,o.createElement)("strong",null,(0,l.__)("This will:","wp-event-solution")),(0,o.createElement)(d.A,{items:[(0,l.__)("Install the theme and switch your site to it","wp-event-solution"),...A,S.length?(0,l.sprintf)(/* translators: %s: for example "12 pages, 3 posts" */ /* translators: %s: for example "12 pages, 3 posts" */
(0,l.__)("Add %s, menus and images","wp-event-solution"),S.join(", ")):(0,l.__)("Add demo events, pages, menus and images","wp-event-solution"),(0,l.__)("Set your home page, menus and theme settings","wp-event-solution")]}),C.length>0&&(0,o.createElement)(c.QX,{style:{marginTop:12}},(0,l.sprintf)(/* translators: %s: plugin names, for example "Elementor, MetForm" */ /* translators: %s: plugin names, for example "Elementor, MetForm" */
(0,l.__)("Already installed and active, so no change: %s.","wp-event-solution"),C.join(", "))),(0,o.createElement)(c.QX,{style:{marginTop:12}},P.length?(0,l.sprintf)(/* translators: %s: for example "10 pages" */ /* translators: %s: for example "10 pages" */
(0,l.__)("Your own events, pages and bookings stay as they are. You have %s right now.","wp-event-solution"),P.join(", ")):(0,l.__)("Your own events, pages and bookings stay as they are.","wp-event-solution"))),(0,o.createElement)(r.A,{checked:h,onChange:e=>g(e.target.checked)},(0,l.__)("Yes, I understand, and I have a backup of my site.","wp-event-solution"))))}},77819(e,t,n){n.d(t,{A:()=>d});var o=n(51609),a=n(86087),l=n(27723),i=n(50400),s=n(428),r=n(55886),p=n(72958),u=n(52444),c=n(65354);function d({template:e,needsPro:t,importDisabled:n,onImport:d,onClose:m}){const[h,g]=(0,a.useState)(!1),[w,v]=(0,a.useState)(!1);return(0,a.useEffect)(()=>{const e=setTimeout(()=>v(!0),12e3);return()=>clearTimeout(e)},[]),(0,a.useEffect)(()=>{const e=e=>"Escape"===e.key&&m();return window.addEventListener("keydown",e),()=>window.removeEventListener("keydown",e)},[m]),(0,o.createElement)(u.no,{role:"dialog","aria-modal":"true","aria-label":e.name},(0,o.createElement)("div",{className:"st-bar"},(0,o.createElement)("h2",null,e.name),(0,o.createElement)("a",{href:e.preview_url,target:"_blank",rel:"noreferrer"},(0,l.__)("Open in new tab","wp-event-solution")," ",(0,o.createElement)(p.A,null)),t?(0,o.createElement)(c.A,null):(0,o.createElement)(i.A,{type:"primary",disabled:n,onClick:d},(0,l.__)("Import","wp-event-solution")),(0,o.createElement)(i.A,{icon:(0,o.createElement)(r.A,null),onClick:m,"aria-label":(0,l.__)("Close preview","wp-event-solution")})),(0,o.createElement)("div",{className:"st-frame"},(0,o.createElement)("iframe",{title:e.name,src:e.preview_url,onLoad:()=>g(!0),sandbox:"allow-scripts allow-same-origin allow-forms allow-popups allow-popups-to-escape-sandbox",referrerPolicy:"no-referrer",style:{opacity:h?1:0}}),!h&&(0,o.createElement)("div",{className:"st-loading",role:"status","aria-live":"polite"},(0,o.createElement)(s.A,{size:"large"}),(0,o.createElement)("p",null,(0,l.__)("Loading preview...","wp-event-solution")),w&&(0,o.createElement)("p",null,(0,l.__)("This is taking longer than usual.","wp-event-solution")," ",(0,o.createElement)("a",{href:e.preview_url,target:"_blank",rel:"noreferrer"},(0,l.__)("Open it in a new tab","wp-event-solution"))))))}},60629(e,t,n){n.d(t,{A:()=>g});var o=n(51609),a=n(86087),l=n(27723),i=n(82654),s=n(50400),r=n(83867),p=n(428),u=n(47409),c=n(32099),d=n(24768),m=n(49346),h=n(52444);function g({run:e,template:t,templateName:n,cancelling:g,onCancel:w}){const v=(0,m.IJ)(),_=(0,m.Dp)(e.step),f=(0,m.PK)(e.status,e.step,e.done,e.total),{token:y}=u.A.useToken(),[E,b]=(0,a.useState)(!1),[x,k]=(0,a.useState)(!1),A=f>=90;return(0,a.useEffect)(()=>{b(!1);const e=setTimeout(()=>b(!0),6e4);return()=>clearTimeout(e)},[e.step,e.done,e.current]),(0,o.createElement)("div",{style:{display:"flex",flexDirection:"column",gap:16}},(0,o.createElement)("div",{style:{display:"flex",alignItems:"center",gap:12}},t&&(0,o.createElement)("img",{src:t.preview_image,alt:"",style:{width:64,height:48,objectFit:"cover",objectPosition:"top",borderRadius:6}}),(0,o.createElement)("div",null,(0,o.createElement)("h2",{style:{margin:0,fontSize:20}},(0,l.sprintf)(/* translators: %s: template name */ /* translators: %s: template name */
(0,l.__)("Importing %s","wp-event-solution"),n)),(0,o.createElement)(h.QX,null,(0,l.__)("This can take a few minutes. Please keep this window open.","wp-event-solution")))),(0,o.createElement)(r.A,{percent:f,strokeColor:y.colorPrimary,"aria-label":(0,l.__)("Import progress","wp-event-solution")}),(0,o.createElement)(h.gj,null,v.map((t,n)=>{const a=n<_,l=n===_;return(0,o.createElement)("li",{key:t.label,"aria-current":l?"step":void 0,className:a?"is-done":l?"is-open":""},a?(0,o.createElement)(d.A,{style:{color:"#16a34a",marginTop:3}}):l?(0,o.createElement)(p.A,{size:"small",style:{marginTop:2}}):(0,o.createElement)("span",{"aria-hidden":!0,className:"st-dot"}),(0,o.createElement)("span",null,t.label,l&&e.total>0&&(0,o.createElement)("span",{className:"st-detail"},` (${e.done} / ${e.total})`,e.current?`: ${e.current}`:"")))})),E&&"running"===e.status&&(0,o.createElement)(i.A,{type:"warning",message:(0,l.__)("This step is taking longer than usual. It is still working, so please wait.","wp-event-solution")}),(0,o.createElement)(h.QX,{style:{fontSize:12}},"busy"===e.status?(0,l.__)("This import is running in another tab. You are only watching its progress.","wp-event-solution"):(0,l.__)("This window cannot be closed while the import runs. To stop it safely, use Cancel import.","wp-event-solution")),"running"===e.status&&(x&&!g?(0,o.createElement)(i.A,{type:"warning",showIcon:!0,message:(0,l.__)("Cancel this import? We will stop and put your site back as it was. The demo will not be added. You can start it again later.","wp-event-solution"),action:(0,o.createElement)("div",{style:{display:"flex",gap:8}},(0,o.createElement)(s.A,{size:"small",onClick:()=>k(!1)},(0,l.__)("Keep importing","wp-event-solution")),(0,o.createElement)(s.A,{size:"small",type:"primary",danger:!0,onClick:()=>{w()}},(0,l.__)("Yes, cancel import","wp-event-solution")))}):(0,o.createElement)("div",{style:{display:"flex",alignItems:"center",justifyContent:"flex-end",gap:12}},g&&(0,o.createElement)(h.QX,{style:{fontSize:12}},(0,l.__)("Stopping safely. This takes a few seconds, longer if a download is in progress.","wp-event-solution")),(0,o.createElement)(c.A,{zIndex:100002,title:A?(0,l.__)("Too late to cancel. Your site is almost ready.","wp-event-solution"):""},(0,o.createElement)("span",null,(0,o.createElement)(s.A,{disabled:A||g,loading:g,onClick:()=>k(!0)},(0,l.__)("Cancel import","wp-event-solution")))))))}},9689(e,t,n){n.d(t,{A:()=>u});var o=n(51609),a=n(86087),l=n(27723),i=n(50400),s=n(87959),r=n(19549),p=n(38349);function u({templateName:e,onRemove:t,onClose:n}){const[u,c]=(0,a.useState)(!1);return(0,o.createElement)(r.A,{open:!0,centered:!0,width:440,maskClosable:!u,onCancel:()=>!u&&n(),title:(0,l.__)("Remove demo content?","wp-event-solution"),footer:(0,o.createElement)(o.Fragment,null,(0,o.createElement)(i.A,{onClick:n,disabled:u},(0,l.__)("Cancel","wp-event-solution")),(0,o.createElement)(i.A,{type:"primary",danger:!0,loading:u,onClick:async()=>{c(!0);const e=await t();c(!1),e&&(s.Ay.success((0,l.sprintf)(/* translators: 1: removed items, 2: kept items */ /* translators: 1: removed items, 2: kept items */
(0,l.__)("%1$d demo items removed, %2$d kept.","wp-event-solution"),e.removed,e.kept.length)),n())}},(0,l.__)("Remove demo content","wp-event-solution")))},(0,o.createElement)("p",null,(0,l.sprintf)(/* translators: %s: template name */ /* translators: %s: template name */
(0,l.__)("This deletes the demo events, posts and unused images that %s added.","wp-event-solution"),e)),(0,o.createElement)(p.A,{items:[(0,l.__)("Deleted items cannot be brought back.","wp-event-solution"),(0,l.__)("Pages, and anything you edited, are kept.","wp-event-solution"),(0,l.__)("Events that have bookings are kept.","wp-event-solution")]}))}},19604(e,t,n){var o=n(51609),a=n(1455),l=n.n(a),i=n(86087),s=n(27723),r=n(82654),p=n(50400),u=n(24768),c=n(4732),d=n(11275),m=n(48244),h=n(49346),g=n(52444),w=n(38349);n.d(t,["$",0,({run:e,cleanUpResult:t,onRetry:n,onCleanUp:a,onClose:l})=>{var d,v,_,f;const[y,E]=(0,i.useState)(null),[b,x]=(0,i.useState)(!1),k="cleaned"===e.status||null!==t,A="tm_cancelled"===e.error?.code,C=(0,h.IJ)(),S=null!==(d=C[(0,h.Dp)(e.step)]?.label)&&void 0!==d?d:(0,s.__)("an unknown step","wp-event-solution"),T=(0,h.Dp)(e.step)>=6,I=null!==(v=e.error?.data?.reasons)&&void 0!==v?v:[],P=[e.error?.code,e.error?.message].filter(Boolean).join(": "),$=async(e,t)=>{E(e),await t(),E(null)};return k?(0,o.createElement)("div",{style:{display:"flex",flexDirection:"column",gap:16}},(0,o.createElement)(g.lU,null,(0,o.createElement)(u.A,{style:{fontSize:48,color:"#16a34a"}}),(0,o.createElement)("h2",null,A?(0,s.__)("Import cancelled","wp-event-solution"):(0,s.__)("Your site is back as it was","wp-event-solution")),(0,o.createElement)("p",null,A?(0,s.__)("Your site is back as it was and the demo was not added. You can start the import again any time.","wp-event-solution"):t?(0,s.sprintf)(/* translators: 1: removed items, 2: kept items */ /* translators: 1: removed items, 2: kept items */
(0,s.__)("%1$d demo items were removed. %2$d items were kept because you changed them.","wp-event-solution"),t.removed,t.kept.length):(0,s.__)("The demo items from this import were removed.","wp-event-solution"))),(0,o.createElement)("div",{style:{display:"flex",justifyContent:"center"}},(0,o.createElement)(p.A,{type:"primary",onClick:l},(0,s.__)("Back to templates","wp-event-solution")))):(0,o.createElement)("div",{style:{display:"flex",flexDirection:"column",gap:16}},(0,o.createElement)(g.lU,null,(0,o.createElement)(c.A,{style:{fontSize:48,color:"#dc2626"}}),(0,o.createElement)("h2",null,(0,s.__)("The import stopped","wp-event-solution")),(0,o.createElement)("p",null,(0,s.sprintf)(/* translators: %s: step name, for example "Installing plugins" */ /* translators: %s: step name, for example "Installing plugins" */
(0,s.__)("It stopped at: %s.","wp-event-solution"),S))),(0,o.createElement)(r.A,{type:"error",message:(0,m.k)(null!==(_=e.error?.code)&&void 0!==_?_:"",null!==(f=e.error?.data)&&void 0!==f?f:{}),description:(I.length>0||P)&&(0,o.createElement)(o.Fragment,null,I.length>0&&(0,o.createElement)(w.A,{items:I.map(e=>(0,m.u)(e,{}))}),P&&(0,o.createElement)("div",{style:{marginTop:8}},(0,o.createElement)(g.z9,{type:"button","aria-expanded":b,style:{fontSize:12},onClick:()=>x(e=>!e)},b?(0,s.__)("Hide technical details","wp-event-solution"):(0,s.__)("Show technical details","wp-event-solution")),b&&(0,o.createElement)("code",{style:{display:"block",marginTop:4,fontSize:12,wordBreak:"break-word"}},P)))}),(0,o.createElement)(g.QX,null,T?(0,s.__)("Your site was switched to the new theme. Clean up to go back.","wp-event-solution"):(0,s.__)("Your site still has its old design.","wp-event-solution")),(0,o.createElement)("div",{style:{display:"flex",flexWrap:"wrap",justifyContent:"center",gap:8}},(0,o.createElement)(p.A,{type:"primary",loading:"retry"===y,disabled:null!==y,onClick:()=>$("retry",n)},(0,s.__)("Try again","wp-event-solution")),(0,o.createElement)(p.A,{loading:"clean"===y,disabled:null!==y,onClick:()=>$("clean",a)},(0,s.__)("Clean up and undo","wp-event-solution")),(0,o.createElement)(p.A,{type:"text",disabled:null!==y,onClick:l},(0,s.__)("Close","wp-event-solution"))))},"S",0,({templateName:e,skipped:t=[],addsEvents:n=!1})=>{const[a,c]=(0,i.useState)(0),m=(0,d.hT)();return(0,i.useEffect)(()=>{l()({path:"/wp/v2/settings"}).then(e=>{var t;return c(Number(null!==(t=e.page_on_front)&&void 0!==t?t:0))}).catch(()=>c(0))},[]),(0,o.createElement)("div",{style:{display:"flex",flexDirection:"column",gap:16}},(0,o.createElement)(g.lU,null,(0,o.createElement)(u.A,{style:{fontSize:48,color:"#16a34a"}}),(0,o.createElement)("h2",null,(0,s.__)("Your new design is live","wp-event-solution")),(0,o.createElement)("p",null,(0,s.sprintf)(/* translators: %s: template name */ /* translators: %s: template name */
(0,s.__)("%s is now set up on your site.","wp-event-solution"),e))),(0,o.createElement)("div",{style:{display:"flex",flexWrap:"wrap",justifyContent:"center",gap:8}},(0,o.createElement)(p.A,{type:"primary",onClick:()=>(0,d.CC)((0,d.R_)())},(0,s.__)("View your site","wp-event-solution")),a>0&&(0,o.createElement)(p.A,{onClick:()=>window.location.assign(`${m}post.php?post=${a}&action=elementor`)},(0,s.__)("Edit home page","wp-event-solution"))),t.length>0&&(0,o.createElement)(r.A,{type:"warning",showIcon:!0,message:(0,s.sprintf)(/* translators: %d: number of images */ /* translators: %d: number of images */
(0,s._n)("%d demo image could not be downloaded from the demo site, so it was skipped. Everything else was imported.","%d demo images could not be downloaded from the demo site, so they were skipped. Everything else was imported.",t.length,"wp-event-solution"),t.length),description:(0,o.createElement)("span",{style:{wordBreak:"break-word",fontSize:12}},t.slice(0,10).join(", "),t.length>10?", ...":"")}),(0,o.createElement)("div",null,(0,o.createElement)("strong",null,(0,s.__)("What to do next","wp-event-solution")),(0,o.createElement)(w.A,{items:[(0,s.__)("Replace the demo text and photos with your own.","wp-event-solution"),(0,o.createElement)(o.Fragment,null,(0,s.__)("Check your menus in","wp-event-solution")," ",(0,o.createElement)("a",{href:`${m}nav-menus.php`},(0,s.__)("Appearance, then Menus","wp-event-solution")),"."),(0,s.__)("Your own events and pages are still there. Nothing of yours was deleted.","wp-event-solution"),...n?[(0,s.__)("Demo events can be removed later from this page.","wp-event-solution")]:[]]})))}])},25385(e,t,n){n.d(t,{A:()=>l});var o=n(51609),a=n(19549);function l({locked:e,onClose:t,children:n}){return(0,o.createElement)(a.A,{open:!0,centered:!0,width:600,footer:null,closable:!e,keyboard:!e,maskClosable:!1,onCancel:()=>!e&&t()},(0,o.createElement)("div",{style:{maxHeight:"75vh",overflowY:"auto"}},n))}},1744(e,t,n){n.d(t,{A:()=>u});var o=n(51609),a=n(27723),l=n(50400),i=n(71524),s=n(77906),r=n(52444),p=n(65354);function u({template:e,importDisabled:t,imported:n=!1,lastImported:u=!1,onPreview:c,onImport:d}){const m="needs_pro"===e.status;return(0,o.createElement)(r.Zp,{$imported:n},(0,o.createElement)("div",{className:"st-shot"},(0,o.createElement)("img",{src:e.preview_image,alt:e.name,loading:"lazy"}),m&&(0,o.createElement)(i.A,{className:"st-badge-left",color:"gold"},(0,a.__)("PRO","wp-event-solution")),n&&(0,o.createElement)(i.A,{className:"st-badge-right",color:"success",icon:(0,o.createElement)(s.A,null)},(0,a.__)("Imported","wp-event-solution")),u&&(0,o.createElement)(i.A,{className:"st-badge-right"},(0,a.__)("Last imported","wp-event-solution"))),(0,o.createElement)("div",{className:"st-body"},(0,o.createElement)("h3",null,e.name),(0,o.createElement)("p",null,e.description),(0,o.createElement)("div",{className:"st-actions"},(0,o.createElement)(l.A,{onClick:c},(0,a.__)("Preview","wp-event-solution")),m?(0,o.createElement)(p.A,null):(0,o.createElement)(l.A,{type:"primary",disabled:t,onClick:d},n?(0,a.__)("Import again","wp-event-solution"):(0,a.__)("Import","wp-event-solution")))))}},65354(e,t,n){n.d(t,{A:()=>r});var o=n(51609),a=n(27723),l=n(50400),i=n(32099),s=n(11275);function r(){const e=(0,s.qP)(),t=e?()=>{window.location.href=`${(0,s.hT)()}plugins.php`}:()=>(0,s.CC)((0,s.mu)());return(0,o.createElement)(i.A,{zIndex:100002,title:e?(0,a.__)("Update Eventin Pro to the latest version to import this template.","wp-event-solution"):(0,a.__)("You need to upgrade to Pro to install or activate this template.","wp-event-solution")},(0,o.createElement)(l.A,{type:"primary",onClick:t},e?(0,a.__)("Update Eventin Pro","wp-event-solution"):(0,a.__)("Upgrade to Pro","wp-event-solution")))}},11275(e,t,n){const o=()=>window.eventinSiteTemplates||{};n.d(t,["CC",0,e=>{window.open(e,"_blank","noopener,noreferrer")},"R_",0,()=>window.localized_data_obj?.site_url||window.location.origin,"Zn",0,()=>o().root||"eventin/site-templates/v1","hT",0,()=>o().adminUrl||(window.ajaxurl?window.ajaxurl.replace("admin-ajax.php",""):"/wp-admin/"),"mu",0,()=>o().pricingUrl||"https://themewinter.com/eventin/pricing/","n5",0,()=>!!o().hardReload,"qP",0,()=>!!o().proActive])},61923(e,t,n){n.r(t),n.d(t,{default:()=>A});var o=n(51609),a=n(56427),l=n(86087),i=n(27723),s=n(50400),r=n(92911),p=n(75063),u=n(80560),c=n(71524),d=n(18062),m=n(27154),h=n(26952),g=n(77819),w=n(60629),v=n(9689),_=n(19604),f=n(25385),y=n(1744),E=n(98672),b=n(81167),x=n(52444),k=n(99914);function A(){var e,t,n,A,C,S,T;const I=(0,k.m)(),[P,$]=(0,l.useState)(null),[R,M]=(0,l.useState)(null),[z,Y]=(0,l.useState)(!1),[D,j]=(0,l.useState)(""),{run:N,templates:U,lastRun:W,activeTheme:X}=I,F=e=>{var t;return null!==(t=U.find(t=>t.id===e))&&void 0!==t?t:null},O=F(P),q=F(R),L=F(null!==(e=N?.template)&&void 0!==e?e:null),Q=null!==(t=null!==(n=L?.name)&&void 0!==n?n:W?.template)&&void 0!==t?t:"",B=e=>W?.template_id?W.template_id===e.id:W?.template===e.name,H=null!==(A=U.find(B))&&void 0!==A?A:null,K=!H||!X||H.themeSlug===X,Z=U.reduce((e,t)=>e.some(e=>e.slug===t.themeSlug)?e:[...e,{slug:t.themeSlug,name:t.themeName}],[]),J=null!==(C=null!==(S=null!==(T=Z.find(e=>e.slug===D)?.slug)&&void 0!==T?T:Z.find(e=>e.slug===X)?.slug)&&void 0!==S?S:Z[0]?.slug)&&void 0!==C?C:"",V="running"===N?.status||"busy"===N?.status,G=V||I.otherImportRunning;return(0,o.createElement)(x.ff,{className:"eventin-page-wrapper"},(0,o.createElement)(a.Fill,{name:m.PQ},(0,o.createElement)(r.A,{justify:"space-between",align:"center",wrap:"wrap",gap:20},(0,o.createElement)(d.A,{title:(0,i.__)("Site Templates","wp-event-solution")}))),(0,o.createElement)(x.Rp,null,W&&(0,o.createElement)(x.QX,null,(0,i.sprintf)(/* translators: 1: template name, 2: date */ /* translators: 1: template name, 2: date */
(0,i.__)("Your site design came from %1$s on %2$s.","wp-event-solution"),W.template,new Date(1e3*W.finished_at).toLocaleDateString()),!K&&(0,i.__)(" Your site now uses a different theme.","wp-event-solution")," ","done"===N?.status&&!I.demoRemoved&&(0,o.createElement)(x.z9,{type:"button",onClick:()=>Y(!0)},(0,i.__)("Remove demo content","wp-event-solution"))),"failed"===N?.status&&!I.showRun&&(0,o.createElement)(b.D,{onDetails:()=>I.setShowRun(!0)}),I.otherImportRunning&&(0,o.createElement)(b.q,null),I.loading?(0,o.createElement)(x.xA,null,[0,1,2].map(e=>(0,o.createElement)(p.A.Node,{key:e,active:!0,style:{width:"100%",height:360}}," "))):I.unavailable?(0,o.createElement)(x.Sv,null,(0,o.createElement)("h3",null,(0,i.__)("Templates are temporarily unavailable","wp-event-solution")),(0,o.createElement)("p",null,(0,i.__)("We could not reach the template server. Please try again in a minute.","wp-event-solution")),(0,o.createElement)(s.A,{type:"primary",loading:I.refreshing,onClick:I.refresh},(0,i.__)("Retry","wp-event-solution"))):(0,o.createElement)(o.Fragment,null,Z.length>0&&(0,o.createElement)(u.A,{activeKey:J,onChange:j,items:Z.map(e=>({key:e.slug,label:(0,o.createElement)("span",null,e.name,e.slug===X&&(0,o.createElement)(c.A,{color:"success",style:{marginLeft:8}},(0,i.__)("Active","wp-event-solution")))}))}),(0,o.createElement)(x.xA,null,U.filter(e=>e.themeSlug===J).map(e=>(0,o.createElement)(y.A,{key:e.id,template:e,importDisabled:G,imported:B(e)&&K,lastImported:B(e)&&!K,onPreview:()=>$(e.id),onImport:()=>M(e.id)}))))),O&&(0,o.createElement)(g.A,{template:O,needsPro:"needs_pro"===O.status,importDisabled:G,onClose:()=>$(null),onImport:()=>{$(null),M(O.id)}}),q&&(0,o.createElement)(h.A,{template:q,onClose:()=>M(null),onConfirm:async()=>{const e=await I.start(q.id);return e&&M(null),e}}),z&&(0,o.createElement)(v.A,{templateName:Q,onRemove:I.removeDemoContent,onClose:()=>Y(!1)}),I.showRun&&N&&(0,o.createElement)(f.A,{locked:"running"===N.status,onClose:I.closeRun},N?V?(0,o.createElement)(w.A,{run:N,template:L,templateName:Q,cancelling:I.cancelling,onCancel:I.cancel}):"done"===N.status?(0,o.createElement)(_.S,{templateName:Q,skipped:N.skipped,addsEvents:(null!==(ee=L?.adds?.events)&&void 0!==ee?ee:0)>0}):(0,o.createElement)(_.$,{run:N,cleanUpResult:I.cleanUpResult,onRetry:I.retry,onCleanUp:I.cleanUp,onClose:I.closeRun}):null),I.showRun&&"done"===N?.status&&(0,o.createElement)(E.A,null));var ee}},48244(e,t,n){var o=n(27723);n.d(t,["k",0,(e,t={})=>{var n,a,l;return"tm_plugin_breaks_site"===e?(0,o.sprintf)(/* translators: %s: plugin name */ /* translators: %s: plugin name */
(0,o.__)("%s caused a site error when it was turned on, so we turned it off again and your site still works. This often means another plugin uses the same code, such as your previous theme's own plugin. Turn that plugin off and try again, or share the technical details with support.","wp-event-solution"),null!==(a=t?.plugin)&&void 0!==a?a:(0,o.__)("A plugin","wp-event-solution")):"tm_theme_breaks_site"===e?(0,o.sprintf)(/* translators: %s: theme name */ /* translators: %s: theme name */
(0,o.__)("Switching to %s caused a site error, so your previous theme is active again and your site still works. This often means a plugin clashes with the new theme, such as your previous theme's own plugin. Turn that plugin off and try again, or share the technical details with support.","wp-event-solution"),null!==(l=t?.theme)&&void 0!==l?l:(0,o.__)("The theme","wp-event-solution")):null!==(n={license_invalid:(0,o.__)("Your Eventin Pro license was not accepted. Check it, then try again.","wp-event-solution"),tm_store_file_unavailable:(0,o.__)("The store has no download link for this template. Contact support.","wp-event-solution"),tm_type_missing:(0,o.__)("A required content type is unavailable. Share the technical details with support.","wp-event-solution"),tm_download_failed:(0,o.__)("A demo file could not be downloaded. Check your internet connection and try again.","wp-event-solution"),tm_download_too_big:(0,o.__)("A download is larger than this tool allows. Please contact support.","wp-event-solution"),tm_bundle_too_big:(0,o.__)("The download would take more disk space than allowed. Please contact support.","wp-event-solution"),tm_finish_theme_not_active:(0,o.__)("Your site is not using the new design. Try again to switch it.","wp-event-solution"),tm_lock_lost:(0,o.__)("Another import took over. Wait for it to finish, then try again.","wp-event-solution")}[e])&&void 0!==n?n:(0,o.__)("Something went wrong while importing. You can try again.","wp-event-solution")},"u",0,(e,t)=>{var n;if(e.startsWith("plugin_update_required:")){var a,l;const n=null!==(a=e.split(":")[1])&&void 0!==a?a:"";return(0,o.sprintf)(/* translators: %s: plugin name */ /* translators: %s: plugin name */
(0,o.__)("Update %s first.","wp-event-solution"),null!==(l=t[n])&&void 0!==l?l:n)}if(e.startsWith("theme_update_required:")){var i,s;const n=null!==(i=e.split(":")[1])&&void 0!==i?i:"";return(0,o.sprintf)(/* translators: %s: theme name */ /* translators: %s: theme name */
(0,o.__)("Update the %s theme first.","wp-event-solution"),null!==(s=t[n])&&void 0!==s?s:n)}return null!==(n={no_permission:(0,o.__)("Only an administrator can import a template.","wp-event-solution"),cannot_install_themes:(0,o.__)("Your account cannot install themes.","wp-event-solution"),cannot_switch_themes:(0,o.__)("Your account cannot switch themes.","wp-event-solution"),cannot_install_plugins:(0,o.__)("Your account cannot install or activate plugins.","wp-event-solution"),filesystem_not_direct:(0,o.__)("WordPress cannot write files on this site. Ask your host to allow plugin installs.","wp-event-solution"),wp_too_old:(0,o.__)("Update WordPress first.","wp-event-solution"),php_too_old:(0,o.__)("Your PHP version is too old. Ask your host to update it.","wp-event-solution"),host_too_old:(0,o.__)("Update Eventin first.","wp-event-solution")}[e])&&void 0!==n?n:(0,o.__)("This site cannot import the template.","wp-event-solution")}])},49346(e,t,n){var o=n(27723);const a=()=>[{label:(0,o.__)("Checking your site","wp-event-solution"),steps:["check"]},{label:(0,o.__)("Downloading demo files","wp-event-solution"),steps:["download","package"]},{label:(0,o.__)("Installing plugins","wp-event-solution"),steps:["snapshot","plugins"]},{label:(0,o.__)("Installing the theme","wp-event-solution"),steps:["theme"]},{label:(0,o.__)("Importing content","wp-event-solution"),steps:["content"]},{label:(0,o.__)("Applying theme settings","wp-event-solution"),steps:["settings"]},{label:(0,o.__)("Switching your site to the new design","wp-event-solution"),steps:["finish_switch"]},{label:(0,o.__)("Publishing pages","wp-event-solution"),steps:["publish"]},{label:(0,o.__)("Fixing links","wp-event-solution"),steps:["links"]},{label:(0,o.__)("Setting home page and menus","wp-event-solution"),steps:["finish_setup"]}],l=e=>a().findIndex(t=>t.steps.includes(e));n.d(t,["Dp",0,l,"IJ",0,a,"PK",0,(e,t,n,o)=>{if("done"===e)return 100;const i=l(t);if(i<0)return 0;const s=o>0?Math.min(n/o,1):0;return Math.round((i+s)/a().length*100)}])},52444(e,t,n){var o=n(69815);const a="var(--etn-text, #202223)",l="var(--etn-text-muted, #6D6D6D)",i="var(--etn-border-subtle, #E5E7EB)",s="var(--etn-bg-card, #fff)",r=o.A.div`
	background-color: var(--etn-bg-page, #f4f6fa);
	padding: 32px;
	min-height: 100vh;

	@media ( max-width: 768px ) {
		padding: 20px;
	}
`,p=o.A.div`
	max-width: 1280px;
	margin: 0 auto;
	display: flex;
	flex-direction: column;
	gap: 16px;
`,u=o.A.div`
	display: grid;
	grid-template-columns: repeat( 3, minmax( 0, 1fr ) );
	gap: 20px;

	@media ( max-width: 1200px ) {
		grid-template-columns: repeat( 2, minmax( 0, 1fr ) );
	}
	@media ( max-width: 700px ) {
		grid-template-columns: minmax( 0, 1fr );
	}
`,c=o.A.div`
	display: flex;
	flex-direction: column;
	overflow: hidden;
	border-radius: 12px;
	background: ${s};
	border: 1px solid ${e=>e.$imported?"#16a34a":i};
	box-shadow: ${e=>e.$imported?"0 0 0 1px #16a34a":"none"};

	.st-shot {
		position: relative;
		aspect-ratio: 4 / 3;
		background: var(--etn-bg-page, #f4f6fa);
	}
	.st-shot img {
		width: 100%;
		height: 100%;
		object-fit: cover;
		object-position: top;
		display: block;
	}
	.st-badge-left {
		position: absolute;
		top: 12px;
		left: 12px;
	}
	.st-badge-right {
		position: absolute;
		top: 12px;
		right: 12px;
	}
	.st-body {
		display: flex;
		flex: 1;
		flex-direction: column;
		gap: 8px;
		padding: 16px;
	}
	.st-body h3 {
		margin: 0;
		font-size: 16px;
		font-weight: 600;
		color: ${a};
	}
	.st-body p {
		margin: 0;
		flex: 1;
		font-size: 14px;
		color: ${l};
	}
	.st-actions {
		display: flex;
		flex-wrap: wrap;
		gap: 8px;
		margin-top: 8px;
	}
`,d=o.A.p`
	margin: 0;
	font-size: 14px;
	color: ${l};
`,m=o.A.button`
	cursor: pointer;
	border: 0;
	background: transparent;
	padding: 0;
	font-size: 14px;
	text-decoration: underline;
	color: var(--etn-primary-text, #6b2ee5);
`,h=o.A.div`
	border-radius: 12px;
	border: 1px solid ${i};
	background: ${s};
	padding: 40px;
	text-align: center;

	h3 {
		margin: 0;
		font-size: 18px;
		color: ${a};
	}
	p {
		margin: 4px 0 16px;
		color: ${l};
	}
`,g=o.A.ul`
	margin: 0;
	padding: 0;
	list-style: none;
	display: flex;
	flex-direction: column;
	gap: 4px;

	li {
		display: flex;
		gap: 8px;
	}
	li::before {
		content: '';
		flex: none;
		width: 4px;
		height: 4px;
		margin-top: 9px;
		border-radius: 50%;
		background: currentColor;
	}
`,w=o.A.div`
	position: fixed;
	inset: 0;
	z-index: 100001;
	display: flex;
	flex-direction: column;
	background: ${s};
	color: ${a};

	.st-bar {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 12px;
		padding: 12px 16px;
		border-bottom: 1px solid ${i};
	}
	.st-bar h2 {
		margin: 0 auto 0 0;
		font-size: 18px;
		font-weight: 600;
		color: ${a};
	}
	.st-frame {
		position: relative;
		flex: 1;
		background: var(--etn-bg-page, #f4f6fa);
	}
	.st-frame iframe {
		position: absolute;
		inset: 0;
		width: 100%;
		height: 100%;
		border: 0;
		background: #fff;
		transition: opacity 0.3s;
	}
	.st-loading {
		position: absolute;
		inset: 0;
		display: flex;
		flex-direction: column;
		align-items: center;
		justify-content: center;
		gap: 12px;
		padding: 0 24px;
		text-align: center;
		background: var(--etn-bg-page, #f4f6fa);
		color: ${l};
	}
	.st-loading p {
		margin: 0;
		font-size: 14px;
	}
`,v=o.A.ol`
	margin: 0;
	padding: 0;
	list-style: none;
	display: flex;
	flex-direction: column;
	gap: 8px;

	li {
		display: flex;
		align-items: flex-start;
		gap: 8px;
		font-size: 14px;
		color: ${l};
	}
	li.is-done,
	li.is-open {
		color: ${a};
	}
	li.is-open {
		font-weight: 500;
	}
	.st-dot {
		flex: none;
		width: 16px;
		height: 16px;
		margin-top: 3px;
		border-radius: 50%;
		border: 1px solid ${l};
	}
	.st-detail {
		font-weight: 400;
		color: ${l};
	}
`,_=o.A.div`
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 8px;
	text-align: center;

	h2 {
		margin: 0;
		font-size: 22px;
		color: ${a};
	}
	p {
		margin: 0;
		color: ${l};
	}
`,f=o.A.div`
	display: flex;
	flex-direction: column;
	gap: 16px;
	/* All the room a centered modal has (header, footer and margins take about 200px), so the checkbox shows without scrolling. */
	max-height: calc( 100vh - 200px );
	overflow-y: auto;
	color: ${a};
	font-size: 14px;
`;n.d(t,["AP",0,g,"QX",0,d,"Rp",0,p,"Sv",0,h,"Zp",0,c,"cw",0,f,"ff",0,r,"gj",0,v,"lU",0,_,"no",0,w,"xA",0,u,"z9",0,m])},99914(e,t,n){var o=n(1455),a=n.n(o),l=n(86087),i=n(27723),s=n(87959),r=n(11275);let p=(0,r.n5)();const u=(e,t="GET",n)=>a()({path:`/${(0,r.Zn)()}${e}`,method:t,...n?{data:n}:{}}),c=e=>new Promise(t=>setTimeout(t,e)),d=e=>(0,i.sprintf)(/* translators: %d: number of items */ /* translators: %d: number of items */
(0,i.__)("%d demo items could not be removed. Try again in a moment.","wp-event-solution"),e),m=e=>{var t,n;return{code:String(null!==(t=e?.code)&&void 0!==t?t:"request_failed"),message:String(null!==(n=e?.message)&&void 0!==n?n:(0,i.__)("The request failed.","wp-event-solution")),data:null}};n.d(t,["m",0,()=>{const[e,t]=(0,l.useState)([]),[n,o]=(0,l.useState)(null),[a,r]=(0,l.useState)(""),[h,g]=(0,l.useState)(!0),[w,v]=(0,l.useState)(!1),[_,f]=(0,l.useState)(null),[y,E]=(0,l.useState)(!1),[b,x]=(0,l.useState)(!1),[k,A]=(0,l.useState)(null),[C,S]=(0,l.useState)(!1),[T,I]=(0,l.useState)(!1),[P,$]=(0,l.useState)(!1),R=(0,l.useRef)(!1),M=(0,l.useCallback)(e=>{var n;t((e=>e.catalog.themes.flatMap(e=>e.templates.map(t=>{var n;const o={[e.slug]:e.name};return[...e.plugins,...null!==(n=t.plugins)&&void 0!==n?n:[]].forEach(e=>{o[e.slug]=e.name}),{...t,themeName:e.name,themeSlug:e.slug,names:o}})))(e)),o(e.last_run),r(null!==(n=e.active_theme)&&void 0!==n?n:""),v(!1)},[]),z=(0,l.useCallback)(async()=>{try{const e=p;p=!1,M(await(e?u("/refresh","POST"):u("")))}catch(e){v(!0)}finally{g(!1)}},[M]),Y=(0,l.useCallback)(async()=>{try{const e=await u("/import/clean-up","POST");if(e.failed?.length)return void s.Ay.error(d(e.failed.length));A(e),f(e=>e?{...e,status:"cleaned"}:e)}catch(e){s.Ay.error(e?.message)}},[]),D=(0,l.useCallback)(async()=>{if(R.current)return;R.current=!0;let e=0;try{for(;;){let t;try{t=await u("/import/step","POST"),e=0}catch(t){if((!t?.code||"fetch_error"===t.code)&&++e<=3){await c(3e3);continue}return void f(e=>e?{...e,status:"failed",error:m(t)}:e)}if(f(e=>({...e,...t})),"busy"!==t.status){if("running"!==t.status)return"failed"===t.status&&"tm_cancelled"===t.error?.code&&($(!1),await Y()),void("done"===t.status&&(S(!1),z()))}else await c(4e3)}}finally{R.current=!1}},[z,Y]),j=(0,l.useCallback)(async()=>{try{const e=await u("/import");if(!e)return;f(e),"running"===e.status&&(E(!0),D())}catch(e){}},[D]);return(0,l.useEffect)(()=>{z(),j()},[z,j]),(0,l.useEffect)(()=>{if(!y||"running"!==_?.status)return;const e=e=>{e.preventDefault(),e.returnValue=""};return window.addEventListener("beforeunload",e),()=>window.removeEventListener("beforeunload",e)},[y,_?.status]),{templates:e,lastRun:n,activeTheme:a,loading:h,unavailable:w,refreshing:T,run:_,showRun:y,setShowRun:E,otherImportRunning:b,cleanUpResult:k,demoRemoved:C,start:async e=>{try{const t=await u("/import","POST",{template:e,consent:!0});return x(!1),A(null),f(t),E(!0),D(),!0}catch(e){var t;"tm_lock_busy"===e?.code&&x(!0);const n={tm_lock_busy:(0,i.__)("Another import is running. Wait for it to finish.","wp-event-solution"),tm_cleanup_incomplete:(0,i.__)("Some items from your last import could not be removed. Open it, use Undo, then start again.","wp-event-solution")};return s.Ay.error(null!==(t=n[e?.code])&&void 0!==t?t:e?.message),!1}},retry:async()=>{try{f(await u("/import/retry","POST")),D()}catch(e){if("tm_retry_not_failed"===e?.code)return void await j();s.Ay.error(e?.message)}},cancel:async()=>{$(!0);try{await u("/import/cancel","POST")}catch(e){$(!1),s.Ay.error("tm_cancel_too_late"===e?.code?(0,i.__)("Too late to cancel. Your site is almost ready.","wp-event-solution"):e?.message)}},cancelling:P,cleanUp:Y,removeDemoContent:async()=>{try{const e=await u("/demo-content/remove","POST");return e.failed?.length?(s.Ay.error(d(e.failed.length)),null):(S(!0),e)}catch(e){return s.Ay.error(e?.message),null}},refresh:async()=>{I(!0);try{M(await u("/refresh","POST"))}catch(e){s.Ay.error("tm_catalog_unavailable"===e?.code?(0,i.__)("Templates are still unavailable. Try again in a minute.","wp-event-solution"):e?.message)}finally{I(!1)}},closeRun:()=>{E(!1),z()}}}])}}]);