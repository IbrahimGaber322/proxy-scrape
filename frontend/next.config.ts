import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  experimental: {
    turbo: false, // Disable Turbopack to avoid font loading issues
  },
  images: {
    domains: ['images.unsplash.com'], // Allow external images
  },
};

export default nextConfig;
