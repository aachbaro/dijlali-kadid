import type { NextConfig } from "next";
const config: NextConfig = {
  output: "standalone",
  turbopack: {root: process.cwd()},
  trailingSlash: true,
  poweredByHeader: false,
  async headers() {
    return [{source:"/:path*",headers:[
      {key:"X-Content-Type-Options",value:"nosniff"},
      {key:"Referrer-Policy",value:"same-origin"},
      {key:"X-Frame-Options",value:"SAMEORIGIN"},
      {key:"X-Djilali-V2",value:"1"},
    ]},{source:"/api/:path*",headers:[{key:"X-Robots-Tag",value:"noindex, nofollow"}]}];
  },
};
export default config;
