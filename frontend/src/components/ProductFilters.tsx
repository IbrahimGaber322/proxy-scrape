import { PaginationParams } from '@/types/product';

interface ProductFiltersProps {
  params: PaginationParams;
  onParamsChange: (params: PaginationParams) => void;
  totalResults?: number;
}

export default function ProductFilters({ params, onParamsChange, totalResults }: ProductFiltersProps) {
  const handleSortChange = (sortBy: string, sortOrder: string) => {
    onParamsChange({
      ...params,
      sort_by: sortBy as PaginationParams['sort_by'],
      sort_order: sortOrder as PaginationParams['sort_order'],
      page: 1 // Reset to first page when sorting changes
    });
  };

  const handleSearchChange = (search: string) => {
    onParamsChange({
      ...params,
      search,
      page: 1 // Reset to first page when search changes
    });
  };

  const handlePerPageChange = (perPage: number) => {
    onParamsChange({
      ...params,
      per_page: perPage,
      page: 1 // Reset to first page when per_page changes
    });
  };

  return (
    <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6 mb-6 text-black focus:outline-none">
      <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between space-y-4 lg:space-y-0 lg:space-x-6">
        
        {/* Search */}
        <div className="flex-1 max-w-md">
          <label htmlFor="search" className="block text-sm font-medium text-gray-700 mb-2">
            Search Products
          </label>
          <div className="relative">
            <input
              id="search"
              type="text"
              placeholder="Search by title or description..."
              value={params.search || ''}
              onChange={(e) => handleSearchChange(e.target.value)}
              className="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent focus:outline-none"
            />
            <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
              <svg className="h-5 w-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
              </svg>
            </div>
          </div>
        </div>

        {/* Sort By */}
        <div className="flex flex-col sm:flex-row sm:items-end space-y-4 sm:space-y-0 sm:space-x-4">
          <div>
            <label htmlFor="sort_by" className="block text-sm font-medium text-gray-700 mb-2">
              Sort By
            </label>
            <select
              id="sort_by"
              value={params.sort_by || 'created_at'}
              onChange={(e) => handleSortChange(e.target.value, params.sort_order || 'desc')}
              className="block w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
            >
              <option value="created_at">Date Added</option>
              <option value="title">Name</option>
              <option value="price">Price</option>
              <option value="stars">Rating</option>
            </select>
          </div>

          {/* Sort Order */}
          <div>
            <label htmlFor="sort_order" className="block text-sm font-medium text-gray-700 mb-2">
              Order
            </label>
            <select
              id="sort_order"
              value={params.sort_order || 'desc'}
              onChange={(e) => handleSortChange(params.sort_by || 'created_at', e.target.value)}
              className="block w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
            >
              <option value="desc">
                {params.sort_by === 'title' ? 'Z-A' : 
                 params.sort_by === 'price' ? 'High to Low' :
                 params.sort_by === 'stars' ? 'High to Low' : 'Newest First'}
              </option>
              <option value="asc">
                {params.sort_by === 'title' ? 'A-Z' : 
                 params.sort_by === 'price' ? 'Low to High' :
                 params.sort_by === 'stars' ? 'Low to High' : 'Oldest First'}
              </option>
            </select>
          </div>

          {/* Items per page */}
          <div>
            <label htmlFor="per_page" className="block text-sm font-medium text-gray-700 mb-2">
              Per Page
            </label>
            <select
              id="per_page"
              value={params.per_page || 20}
              onChange={(e) => handlePerPageChange(Number(e.target.value))}
              className="block w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
            >
              <option value={12}>12</option>
              <option value={20}>20</option>
              <option value={50}>50</option>
              <option value={100}>100</option>
            </select>
          </div>
        </div>

        {/* Results count */}
        {totalResults !== undefined && (
          <div className="text-sm text-gray-600">
            {totalResults} result{totalResults !== 1 ? 's' : ''}
          </div>
        )}
      </div>
    </div>
  );
}