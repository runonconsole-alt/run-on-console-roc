import React, { useState, useEffect } from 'react';
import { AppProvider, useApp } from './context/AppContext';
import { Header } from './components/Header';
import { HomeView } from './components/HomeView';
import { CategoriesView } from './components/CategoriesView';
import { ProductsView } from './components/ProductsView';
import { BlogsView } from './components/BlogsView';
import { AboutView } from './components/AboutView';
import { AuthorView } from './components/AuthorView';
import { NotFoundView } from './components/NotFoundView';
import { WriteForUsView } from './components/WriteForUsView';
import { SuggestionsView } from './components/SuggestionsView';
import { TermsAndConditionsView } from './components/TermsAndConditionsView';
import { PrivacyPolicyView } from './components/PrivacyPolicyView';
import { ContactView } from './components/ContactView';
import { GameCompatibilityView } from './components/GameCompatibilityView';
import { AuthView } from './components/AuthView';
import { ProfileView } from './components/ProfileView';
import { ValuePropsFooter } from './components/ValuePropsFooter';
import { CompareDrawer } from './components/CompareDrawer';
// ROC Agent (server chat) is not enabled yet; the built-in assistant is used, as on the live site.

const MainRouter = () => {
  const { currentPage, is404 } = useApp();
  const [navigating, setNavigating] = useState(false);

  useEffect(() => {
    if (is404) {
      setNavigating(false);
      return;
    }
    setNavigating(true);
    const timer = setTimeout(() => setNavigating(false), 200);
    return () => clearTimeout(timer);
  }, [currentPage, is404]);

  return (
    <div className="min-h-screen bg-[#F8FAFC] text-[#0F172A] flex flex-col font-body relative" suppressHydrationWarning>
      
      {/* Route Progress Indicator (Disabled completely on 404 views) */}
      <div 
        className={`fixed top-0 left-0 right-0 h-0.5 bg-gradient-to-r from-emerald-500 via-teal-400 to-emerald-300 z-50 transition-opacity duration-200 ${
          navigating && !is404 ? 'opacity-100' : 'opacity-0 pointer-events-none'
        }`} 
      />

      {/* Deploy 251: keyboard users can jump past the menu to the page itself. */}
      <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[100] focus:bg-white focus:text-emerald-800 focus:font-bold focus:px-4 focus:py-3 focus:rounded-xl focus:shadow-lg">Skip to content</a>

      {/* Primary Navigation Header */}
      <Header />

      {/* Main Routed Page Content (Opacity transition disabled completely on 404 views) */}
      <main id="main" className={`flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 ${
        is404 ? 'opacity-100' : `transition-opacity duration-200 ${navigating ? 'opacity-90' : 'opacity-100'}`
      }`}>
        {is404 ? (
          <NotFoundView />
        ) : (
          <>
            {currentPage === 'home' && <HomeView />}
            {currentPage === 'categories' && <CategoriesView />}
            {currentPage === 'compatibility' && <GameCompatibilityView />}
            {currentPage === 'products' && <ProductsView />}
            {currentPage === 'blogs' && <BlogsView />}
            {currentPage === 'about' && <AboutView />}
            {currentPage === 'author' && <AuthorView />}
            {currentPage === 'write-for-us' && <WriteForUsView />}
            {currentPage === 'suggestions' && <SuggestionsView />}
            {currentPage === 'policy' && <PrivacyPolicyView />}
            {currentPage === 'terms-and-conditions' && <TermsAndConditionsView />}
            {currentPage === 'privacy-policy' && <PrivacyPolicyView />}
            {currentPage === 'contact' && <ContactView />}
            {currentPage === 'auth' && <AuthView />}
            {currentPage === 'profile' && <ProfileView />}
          </>
        )}
      </main>

      {/* Rich Multi-Column Footer with About Snippet, Social Media Hub & Policy Links */}
      <ValuePropsFooter />

      {/* Side-by-side Hardware Compare Drawer */}
      <CompareDrawer />

      {/* Global ROC Gaming, Product & Hardware Assistant Agent */}

    </div>
  );
};

export default function App({ initialUrl = null }) {
  // After hydration: CMS site-builder edits (/roc-edits.js) can be applied safely now.
  useEffect(() => {
    window.__ROC_HYDRATED = true;
    window.dispatchEvent(new Event('roc:hydrated'));
  }, []);
  return (
    <AppProvider initialUrl={initialUrl}>
      <MainRouter />
    </AppProvider>
  );
}
