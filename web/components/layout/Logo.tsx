import Link from "next/link";

export function Logo({ className = "" }: { className?: string }) {
  return (
    <Link href="/" aria-label="gönderbi anasayfa" className={`font-bold tracking-[-0.04em] leading-none ${className}`}>
      g<span className="logo-o">o</span>nderbi
    </Link>
  );
}
