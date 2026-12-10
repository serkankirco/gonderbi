import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  // Cache Components kapalı: 404/301 durum kodlarının akış başlamadan belirlenmesi SEO için şart.
  images: { unoptimized: true }, // görseller R2'de hazır WebP (1200/400)
  poweredByHeader: false,
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
};

export default nextConfig;
