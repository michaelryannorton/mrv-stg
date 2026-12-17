import{O as d,j as e,L as l}from"./app-Bch56M3J.js";import{c as r}from"./index-AaQE2BS4.js";import{c as o}from"./createLucideIcon-B9sJ3cIX.js";import{P as h}from"./panel-CBwwrR6W.js";import{A as x}from"./app-layout-CnWm-8w2.js";import{S as u}from"./layout-Dz8xMcwT.js";/* empty css            */import"./button-BpYYB2Yi.js";import"./input-B2xVx80s.js";import"./index-DGLNDklc.js";import"./index-CicLFBR0.js";import"./index-CXXG-qTT.js";import"./x-DG9C3Evg.js";import"./i18n-C1Lhcax_.js";import"./users-round-Dctxt-dd.js";import"./check-l0_7V0iK.js";import"./index-l-oi3hon.js";import"./tab-nav-QQ2IhMzS.js";/**
 * @license lucide-react v0.475.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const y=[["rect",{width:"20",height:"14",x:"2",y:"3",rx:"2",key:"48i651"}],["line",{x1:"8",x2:"16",y1:"21",y2:"21",key:"1svkeh"}],["line",{x1:"12",x2:"12",y1:"17",y2:"21",key:"vw1qmm"}]],g=o("Monitor",y);/**
 * @license lucide-react v0.475.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const k=[["path",{d:"M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z",key:"a7tn18"}]],f=o("Moon",k);/**
 * @license lucide-react v0.475.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const b=[["circle",{cx:"12",cy:"12",r:"4",key:"4exip2"}],["path",{d:"M12 2v2",key:"tus03m"}],["path",{d:"M12 20v2",key:"1lh1kg"}],["path",{d:"m4.93 4.93 1.41 1.41",key:"149t6j"}],["path",{d:"m17.66 17.66 1.41 1.41",key:"ptbguv"}],["path",{d:"M2 12h2",key:"1t8f8n"}],["path",{d:"M20 12h2",key:"1q8mjw"}],["path",{d:"m6.34 17.66-1.41 1.41",key:"1m8zz5"}],["path",{d:"m19.07 4.93-1.41 1.41",key:"1shlcs"}]],j=o("Sun",b);function v({className:a="",...n}){const{appearance:s,updateAppearance:i}=d(),p=[{value:"light",icon:j,label:"Light"},{value:"dark",icon:f,label:"Dark"},{value:"system",icon:g,label:"System"}];return e.jsx("div",{className:r("bg-muted inline-flex gap-1 rounded-lg p-1",a),...n,children:p.map(({value:t,icon:c,label:m})=>e.jsxs("button",{onClick:()=>i(t),className:r("flex items-center rounded-md px-3.5 py-1.5 transition-colors",s===t?"bg-card text-foreground border-control-border border shadow-xs":"text-muted-foreground hover:bg-accent hover:text-foreground"),children:[e.jsx(c,{className:"-ml-1 h-4 w-4"}),e.jsx("span",{className:"ml-1.5 text-sm",children:m})]},t))})}const A=[{title:"Appearance settings",href:"/settings/appearance"}];function Z(){return e.jsxs(x,{breadcrumbs:A,children:[e.jsx(l,{title:"Appearance settings"}),e.jsx(u,{children:e.jsx(h,{title:"Appearance settings",description:"Update your account's appearance settings",children:e.jsx(v,{})})})]})}export{Z as default};
