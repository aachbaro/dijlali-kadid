"use client";
import {useEffect,useRef,type ReactNode}from"react";
export default function Revelation({children,classe=""}:{children:ReactNode;classe?:string}){
 const ref=useRef<HTMLDivElement>(null);
 useEffect(()=>{
  const e=ref.current;if(!e||matchMedia("(prefers-reduced-motion: reduce)").matches)return;
  if(e.getBoundingClientRect().top<innerHeight)return;
  e.classList.add("reveler-attente");
  const obs=new IntersectionObserver(entrees=>{if(entrees.some(x=>x.isIntersecting)){e.classList.remove("reveler-attente");obs.disconnect();}},{rootMargin:"30px",threshold:.04});
  obs.observe(e);return()=>obs.disconnect();
 },[]);
 return <div ref={ref}className={"reveler "+classe}>{children}</div>;
}
