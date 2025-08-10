import Image from 'next/image';
import { Product } from '@/types/product';

interface ProductCardProps {
  product: Product;
  showDescription?: boolean;
}

export default function ProductCard({ product, showDescription = true }: ProductCardProps) {
  const formatPrice = (price: number) => {
    return new Intl.NumberFormat('en-US', {
      style: 'currency',
      currency: 'USD',
    }).format(price);
  };

  const formatDate = (dateString: string) => {
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
    });
  };

  const renderStars = (rating?: number) => {
    if (!rating || rating === 0) return null;
    
    const fullStars = Math.floor(rating);
    const hasHalfStar = rating % 1 !== 0;
    const emptyStars = 5 - Math.ceil(rating);
    
    return (
      <div className="flex items-center space-x-1">
        <div className="flex">
          {/* Full stars */}
          {[...Array(fullStars)].map((_, i) => (
            <svg key={i} className="w-4 h-4 text-yellow-400 fill-current" viewBox="0 0 20 20">
              <path d="M10 15l-5.878 3.09 1.123-6.545L.489 6.91l6.572-.955L10 0l2.939 5.955 6.572.955-4.756 4.635 1.123 6.545z"/>
            </svg>
          ))}
          {/* Half star */}
          {hasHalfStar && (
            <svg className="w-4 h-4 text-yellow-400" viewBox="0 0 20 20">
              <defs>
                <linearGradient id="half">
                  <stop offset="50%" stopColor="currentColor"/>
                  <stop offset="50%" stopColor="#e5e7eb"/>
                </linearGradient>
              </defs>
              <path fill="url(#half)" d="M10 15l-5.878 3.09 1.123-6.545L.489 6.91l6.572-.955L10 0l2.939 5.955 6.572.955-4.756 4.635 1.123 6.545z"/>
            </svg>
          )}
          {/* Empty stars */}
          {[...Array(emptyStars)].map((_, i) => (
            <svg key={i} className="w-4 h-4 text-gray-300 fill-current" viewBox="0 0 20 20">
              <path d="M10 15l-5.878 3.09 1.123-6.545L.489 6.91l6.572-.955L10 0l2.939 5.955 6.572.955-4.756 4.635 1.123 6.545z"/>
            </svg>
          ))}
        </div>
        <span className="text-sm text-gray-700 ml-1 font-medium">({Number(rating).toFixed(1)})</span>
      </div>
    );
  };

  return (
    <div className="bg-white rounded-lg shadow-md overflow-hidden hover:shadow-xl transition-all duration-300 transform hover:-translate-y-2 border border-gray-100">
      <div className="relative h-48 bg-gradient-to-br from-gray-50 to-gray-100">
        {product.image_url ? (
          <Image
            src={product.image_url}
            alt={product.title}
            fill
            className="object-cover"
            sizes="(max-width: 768px) 100vw, (max-width: 1200px) 50vw, 33vw"
            onError={(e) => {
              const target = e.target as HTMLImageElement;
              target.style.display = 'none';
            }}
          />
        ) : (
          <div className="flex flex-col items-center justify-center h-full text-gray-500">
            <div className="bg-white rounded-full p-3 shadow-sm mb-2">
              <svg
                className="w-8 h-8 text-gray-400"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  strokeWidth={2}
                  d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"
                />
              </svg>
            </div>
            <span className="text-xs font-medium text-gray-400 bg-white bg-opacity-75 px-2 py-1 rounded">
              No Image
            </span>
          </div>
        )}
        
        {/* Stars overlay */}
        {product.stars && (
          <div className="absolute top-2 right-2 bg-white bg-opacity-90 rounded-md px-2 py-1">
            {renderStars(product.stars)}
          </div>
        )}
      </div>
      
      <div className="p-4 space-y-3">
        <div>
          <h3 className="text-lg font-semibold text-gray-800 mb-1 line-clamp-2 leading-tight">
            {product.title}
          </h3>
          
          {/* Stars below title if not in overlay */}
          {product.stars && !showDescription && (
            <div className="mb-2">
              {renderStars(product.stars)}
            </div>
          )}
        </div>
        
        {/* Description */}
        {showDescription && product.description && (
          <p className="text-sm text-gray-700 line-clamp-2 leading-relaxed">
            {product.description}
          </p>
        )}
        
        {/* Stars below description */}
        {showDescription && product.stars && (
          <div>
            {renderStars(product.stars)}
          </div>
        )}
        
        <div className="flex items-center justify-between pt-3 border-t border-gray-150">
          <span className="text-2xl font-bold text-emerald-600">
            {formatPrice(product.price)}
          </span>
          
          <div className="flex flex-col items-end space-y-1">
            <span className="text-xs text-gray-600 font-medium">
              {formatDate(product.created_at)}
            </span>
            {product.url && (
              <a
                href={product.url}
                target="_blank"
                rel="noopener noreferrer"
                className="text-xs text-blue-600 hover:text-blue-700 font-medium flex items-center transition-colors duration-200 bg-blue-50 hover:bg-blue-100 px-2 py-1 rounded-md"
              >
                View Product
                <svg className="w-3 h-3 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                </svg>
              </a>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
