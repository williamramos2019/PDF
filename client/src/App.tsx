import { Switch, Route } from "wouter";
import { queryClient } from "./lib/queryClient";
import { QueryClientProvider } from "@tanstack/react-query";
import { Toaster } from "@/components/ui/toaster";
import { TooltipProvider } from "@/components/ui/tooltip";
import NotFound from "@/pages/not-found";
import Dashboard from "@/pages/dashboard";
import Rentals from "@/pages/rentals";
import NewRental from "@/pages/new-rental";
import Substitution from "@/pages/substitution";
import Inventory from "@/pages/inventory";
import Suppliers from "@/pages/suppliers";
import Categories from "@/pages/categories";
import Reports from "@/pages/reports";

function Router() {
  return (
    <Switch>
      <Route path="/" component={Dashboard} />
      <Route path="/dashboard" component={Dashboard} />
      <Route path="/rentals/new" component={NewRental} />
      <Route path="/rentals/substitution" component={Substitution} />
      <Route path="/rentals/reports" component={Reports} />
      <Route path="/rentals" component={Rentals} />
      <Route path="/inventory" component={Inventory} />
      <Route path="/suppliers" component={Suppliers} />
      <Route path="/categories" component={Categories} />
      <Route path="/reports" component={Reports} />
      {/* Fallback to 404 */}
      <Route component={NotFound} />
    </Switch>
  );
}

function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <TooltipProvider>
        <Toaster />
        <Router />
      </TooltipProvider>
    </QueryClientProvider>
  );
}

export default App;
