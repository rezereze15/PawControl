import RevenueForecast from "./RevenueForecast";
import ExpectedVisits from "./ExpectedVisits";
import SuppliesRunningOut from "./SuppliesRunningOut";

/** Forecasts tab of the Sales Reports (App\Support\SalesForecast). */
export default function ForecastsTab({ forecast }) {
    return (<>
      <p className="text-xs text-gray-500">Forecasts always use the latest history, so the period buttons and dates above don't change them.</p>
      <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <div className="min-w-0 lg:col-span-2"><RevenueForecast revenue={forecast.revenue}/></div>
        <ExpectedVisits visits={forecast.visits}/>
      </div>
      <SuppliesRunningOut supplies={forecast.supplies}/>
    </>);
}
