import { ScrapeResult } from "@/types/scrape";

interface StatusMessageProps {
  result?: ScrapeResult | null;
  error?: string | null;
}

export default function StatusMessage({ result, error }: StatusMessageProps) {
  if (error) {
    return (
      <div className="mt-6 bg-gradient-to-r from-red-50 to-pink-50 border border-red-200 rounded-lg p-4 shadow-sm">
        <div className="flex items-start">
          <div className="flex-shrink-0">
            <svg
              className="w-5 h-5 text-red-600 mt-0.5"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                strokeLinecap="round"
                strokeLinejoin="round"
                strokeWidth={2}
                d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
              />
            </svg>
          </div>
          <div className="ml-3">
            <h3 className="text-sm font-medium text-red-800 mb-1">Error</h3>
            <p className="text-sm text-red-700">{error}</p>
          </div>
        </div>
      </div>
    );
  }

  if (result) {
    return (
      <div
        className={`mt-6 border rounded-lg p-4 shadow-sm ${
          result.success
            ? "bg-gradient-to-r from-green-50 to-emerald-50 border-green-200"
            : "bg-gradient-to-r from-red-50 to-pink-50 border-red-200"
        }`}
      >
        <div className="flex items-start">
          <div className="flex-shrink-0">
            <svg
              className={`w-5 h-5 mt-0.5 ${
                result.success ? "text-green-600" : "text-red-600"
              }`}
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              {result.success ? (
                <path
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  strokeWidth={2}
                  d="M5 13l4 4L19 7"
                />
              ) : (
                <path
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  strokeWidth={2}
                  d="M6 18L18 6M6 6l12 12"
                />
              )}
            </svg>
          </div>
          <div className="ml-3">
            <h3
              className={`text-sm font-medium mb-1 ${
                result.success ? "text-green-800" : "text-red-800"
              }`}
            >
              {result.success ? "Success!" : "Failed"}
            </h3>
            <p
              className={`text-sm ${
                result.success ? "text-green-700" : "text-red-700"
              }`}
            >
              {result.message}
            </p>
            {result.success && result.inserted && (
              <div className="mt-2 text-sm text-green-700 font-medium">
                ✨ {result.inserted} products{" "}
                {result.inserted === 1 ? "was" : "were"} successfully scraped
              </div>
            )}
          </div>
        </div>
      </div>
    );
  }

  return null;
}