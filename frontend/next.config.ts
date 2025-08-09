import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  images: { domains: ["images.unsplash.com", "webscraper.io"] },
  output: "standalone",
};

export default nextConfig;
