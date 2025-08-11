interface ScrapeInstructionsProps {
  onUrlSelect: (url: string) => void;
}

export default function ScrapeInstructions({ onUrlSelect }: ScrapeInstructionsProps) {
  const testUrls = [
    {
      name: "Laptop Category",
      url: "https://webscraper.io/test-sites/e-commerce/allinone/computers/laptops",
      type: "category"
    },
    {
      name: "Single Product",
      url: "https://webscraper.io/test-sites/e-commerce/allinone/product/60",
      type: "product"
    }
  ];

  return (
    <div className="bg-gradient-to-br from-white to-blue-50 rounded-xl shadow-lg border border-blue-100 p-6">
      <div className="flex items-center mb-6">
        <div className="bg-gradient-to-r from-blue-500 to-indigo-600 rounded-lg p-2 mr-3">
          <svg
            className="w-6 h-6 text-white"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          >
            <path
              strokeLinecap="round"
              strokeLinejoin="round"
              strokeWidth={2}
              d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
            />
          </svg>
        </div>
        <h2 className="text-xl font-semibold text-gray-900">
          How to Scrape Products
        </h2>
      </div>

      <div className="space-y-4">
        <div className="flex items-start">
          <div className="flex-shrink-0 w-8 h-8 bg-blue-100 text-blue-600 rounded-full flex items-center justify-center text-sm font-medium">
            1
          </div>
          <div className="ml-4">
            <h3 className="font-medium text-gray-900">Enter a Product URL</h3>
            <p className="text-gray-600 text-sm mt-1">
              Paste a URL from an eCommerce site. It can be a single product
              page or a category page.
            </p>
          </div>
        </div>

        <div className="flex items-start">
          <div className="flex-shrink-0 w-8 h-8 bg-blue-100 text-blue-600 rounded-full flex items-center justify-center text-sm font-medium">
            2
          </div>
          <div className="ml-4">
            <h3 className="font-medium text-gray-900">Choose Scraping Mode</h3>
            <p className="text-gray-600 text-sm mt-1">
              For single products, leave Deep crawl unchecked. For category
              pages, enable it to follow product links.
            </p>
          </div>
        </div>

        <div className="flex items-start">
          <div className="flex-shrink-0 w-8 h-8 bg-blue-100 text-blue-600 rounded-full flex items-center justify-center text-sm font-medium">
            3
          </div>
          <div className="ml-4">
            <h3 className="font-medium text-gray-900">Start Scraping</h3>
            <p className="text-gray-600 text-sm mt-1">
              Click the scrape button and wait. Scraped products will appear
              below and be saved to your database.
            </p>
          </div>
        </div>
      </div>

      <div className="mt-6 bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-200 rounded-lg p-4">
        <h4 className="font-semibold text-blue-900 mb-3 flex items-center">
          <span className="text-xl mr-2">💡</span>
          Try these test URLs:
        </h4>
        <div className="space-y-2 text-sm">
          {testUrls.map((testUrl, index) => (
            <div key={index}>
              <strong className="text-gray-900">{testUrl.name}:</strong>
              <button
                onClick={() => onUrlSelect(testUrl.url)}
                className="ml-2 text-blue-600 hover:text-blue-800 underline cursor-pointer inline-flex items-center"
              >
                {testUrl.url}
                <svg
                  className="w-4 h-4 ml-2 flex-shrink-0"
                  fill="none"
                  stroke="currentColor"
                  viewBox="0 0 24 24"
                >
                  <path
                    strokeLinecap="round"
                    strokeLinejoin="round"
                    strokeWidth={2}
                    d="M13 7l5 5m0 0l-5 5m5-5H6"
                  />
                </svg>
              </button>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}