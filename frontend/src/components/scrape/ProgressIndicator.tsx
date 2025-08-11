import { ProgressState } from "@/types/scrape";

interface ProgressIndicatorProps {
  progress: ProgressState;
}

export default function ProgressIndicator({ progress }: ProgressIndicatorProps) {
  const getProgressIcon = () => {
    switch (progress.phase) {
      case "analyzing":
        return (
          <path
            strokeLinecap="round"
            strokeLinejoin="round"
            strokeWidth={2}
            d="M9 5H7a2 2 0 00-2 2v6a2 2 0 002 2h6a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"
          />
        );
      case "scraping":
        return (
          <path
            strokeLinecap="round"
            strokeLinejoin="round"
            strokeWidth={2}
            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"
          />
        );
      case "processing":
        return (
          <path
            strokeLinecap="round"
            strokeLinejoin="round"
            strokeWidth={2}
            d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"
          />
        );
      case "complete":
        return (
          <path
            strokeLinecap="round"
            strokeLinejoin="round"
            strokeWidth={2}
            d="M5 13l4 4L19 7"
          />
        );
    }
  };

  const getProgressWidth = () => {
    switch (progress.phase) {
      case "analyzing":
        return "25%";
      case "scraping":
        return "60%";
      case "processing":
        return "85%";
      case "complete":
        return "100%";
      default:
        return "0%";
    }
  };

  return (
    <div className="mt-4 bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-200 rounded-lg p-4">
      <div className="flex items-center justify-between mb-3">
        <div className="flex items-center">
          <div className="animate-pulse bg-blue-500 rounded-full p-1 mr-2">
            <svg
              className="w-4 h-4 text-white"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              {getProgressIcon()}
            </svg>
          </div>
          <span className="font-medium text-blue-900 capitalize">
            {progress.phase}
          </span>
        </div>
        <span className="text-sm text-blue-700 font-mono">
          {progress.elapsed}s
        </span>
      </div>
      <p className="text-sm text-blue-800 mb-3">{progress.message}</p>

      {/* Progress Bar */}
      <div className="w-full bg-blue-100 rounded-full h-2">
        <div
          className="bg-gradient-to-r from-blue-600 to-indigo-600 h-2 rounded-full transition-all duration-500 animate-pulse"
          style={{ width: getProgressWidth() }}
        />
      </div>
    </div>
  );
}