export interface ScrapeResult {
  success: boolean;
  message: string;
  inserted?: number;
}

export interface ProgressState {
  phase: "analyzing" | "scraping" | "processing" | "complete";
  message: string;
  elapsed: number;
}

export interface ScrapeFormData {
  url: string;
  deep: boolean;
  maxPages: number;
}