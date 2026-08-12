import type { Metadata } from "next";
import "./globals.css";

export const metadata: Metadata = {
  title: "School ERP + LMS · Universal Education Platform",
  description:
    "Complete multi-role School Management System, ERP and LMS product workspace.",
  other: {
    "codex-preview": "development",
  },
  icons: {
    icon: "/favicon.svg",
    shortcut: "/favicon.svg",
  },
};

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html lang="en">
      <body>{children}</body>
    </html>
  );
}
