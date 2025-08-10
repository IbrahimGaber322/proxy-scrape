import { PaginationInfo } from '@/types/product';

interface PaginationProps {
  pagination: PaginationInfo;
  onPageChange: (page: number) => void;
}

export default function Pagination({ pagination, onPageChange }: PaginationProps) {
  const { current_page, last_page, total, from, to } = pagination;

  // Don't show pagination if there's only one page
  if (last_page <= 1) return null;

  // Generate page numbers to display
  const getPageNumbers = () => {
    const pages: (number | string)[] = [];
    const maxVisiblePages = 7;

    if (last_page <= maxVisiblePages) {
      // Show all pages if we have few pages
      for (let i = 1; i <= last_page; i++) {
        pages.push(i);
      }
    } else {
      // Always show first page
      pages.push(1);

      if (current_page > 4) {
        pages.push('...');
      }

      // Show pages around current page
      const start = Math.max(2, current_page - 2);
      const end = Math.min(last_page - 1, current_page + 2);

      for (let i = start; i <= end; i++) {
        pages.push(i);
      }

      if (current_page < last_page - 3) {
        pages.push('...');
      }

      // Always show last page
      if (last_page > 1) {
        pages.push(last_page);
      }
    }

    return pages;
  };

  const pageNumbers = getPageNumbers();

  return (
    <div className="bg-white px-4 py-6 border-t border-gray-200 rounded-b-lg">
      <div className="flex items-center justify-between">
        {/* Results info */}
        <div className="text-sm text-gray-700">
          Showing <span className="font-medium">{from || 0}</span> to{' '}
          <span className="font-medium">{to || 0}</span> of{' '}
          <span className="font-medium">{total}</span> results
        </div>

        {/* Pagination */}
        <div className="flex items-center space-x-2">
          {/* Previous button */}
          <button
            onClick={() => onPageChange(current_page - 1)}
            disabled={current_page <= 1}
            className="relative inline-flex items-center px-3 py-2 text-sm font-medium text-gray-500 bg-white border border-gray-300 rounded-md hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed"
          >
            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 19l-7-7 7-7" />
            </svg>
            Previous
          </button>

          {/* Page numbers */}
          <div className="flex items-center space-x-1">
            {pageNumbers.map((page, index) => (
              <button
                key={index}
                onClick={() => typeof page === 'number' ? onPageChange(page) : undefined}
                disabled={typeof page === 'string'}
                className={`
                  relative inline-flex items-center px-4 py-2 text-sm font-medium rounded-md cursor-pointer
                  ${
                    page === current_page
                      ? 'bg-blue-600 text-white border border-blue-600'
                      : typeof page === 'string'
                      ? 'text-gray-400'
                      : 'text-gray-700 bg-white border border-gray-300 hover:bg-gray-50'
                  }
                `}
              >
                {page}
              </button>
            ))}
          </div>

          {/* Next button */}
          <button
            onClick={() => onPageChange(current_page + 1)}
            disabled={current_page >= last_page}
            className="relative cursor-pointer inline-flex items-center px-3 py-2 text-sm font-medium text-gray-500 bg-white border border-gray-300 rounded-md hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed"
          >
            Next
            <svg className="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 5l7 7-7 7" />
            </svg>
          </button>
        </div>
      </div>
    </div>
  );
}