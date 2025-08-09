import { NextResponse } from 'next/server';

const BACKEND_API_URL = process.env.BACKEND_API_URL || 'http://localhost:8000/api';

export async function GET() {
  return NextResponse.json({
    success: true,
    message: 'Next.js API route is working',
    backend_url: BACKEND_API_URL,
    environment: process.env.NODE_ENV,
    timestamp: new Date().toISOString()
  });
}
