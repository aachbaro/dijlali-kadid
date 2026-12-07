import type{Metadata}from"next";
import {collection}from"../../lib/catalogue";
import Collection from"../../components/Collection";
export const metadata:Metadata={title:"Les peintures"};
export default async function Page(){return <div className="page-collection"><Collection oeuvres={await collection()}/></div>;}
