import type { Metadata } from "next";
import "./globals.css";
import "./preskool-theme.css";
import "./school-routes.css";
import "./school-rewards-workspace.css";
import "./school-context.css";
import "./school-enterprise.css";
import "./school-sis-workspace.css";
import "./school-academic-workspace.css";
import "./school-admissions-finance-workspace.css";
import "./school-lms-communications-workspace.css";
import { SchoolSessionProvider } from "./school-session";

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
      <body><SchoolSessionProvider>{children}</SchoolSessionProvider></body>
    </html>
  );
}