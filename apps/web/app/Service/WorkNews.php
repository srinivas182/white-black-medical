<?php

declare(strict_types=1);

namespace App\Service;

/** What a message about work, a loan or a quote can say. Fixed sentences only: nobody can put a name or a price into a message. */
enum WorkNews: string
{
    case WorkAsked = 'A centre asks for work on a machine. Please answer.';
    case WorkFree = 'The vendor comes. Nothing is to pay.';
    case WorkPriced = 'The vendor wrote a price. Say yes or no.';
    case WorkRefused = 'The vendor cannot do it. You can ask somebody else.';
    case PriceYes = 'The centre said yes to the price. Plan a technician.';
    case PriceNo = 'The centre said no to the price.';
    case WorkStopped = 'The centre does not need it any more.';
    case WorkPlanned = 'A technician comes. The day and your code are on the page.';
    case WorkDone = 'The machine was looked after. Please look at it and sign.';
    case WorkUnsafe = 'The machine is not safe. Do not use it.';
    case WorkAway = 'The machine is in the workshop of the vendor.';
    case WorkLate = 'A centre still waits for your answer about a machine.';
    case WorkNeedsYou = 'Something about this work needs you.';
    case LoanOffered = 'You can borrow a machine while yours is repaired. Read what counts, then say yes or no.';
    case LoanYes = 'The centre takes the loan machine. Plan who brings it.';
    case LoanNo = 'The centre does not need the loan machine.';
    case LoanPlanned = 'Somebody comes with the loan machine, or for it. The day and your code are on the page.';
    case LoanDue = 'The loan machine goes back soon. Delete data of patients from it first.';
    case LoanLate = 'The loan machine should have come back. Please call each other.';
    case LoanLonger = 'You can keep the loan machine longer. The new day is on the page.';
    case QuoteAsked = 'A centre asks for a price. Please answer.';
    case QuoteCheck = 'A sales agent wants to give more off than allowed alone. Say yes or change it.';
    case QuoteSent = 'The vendor wrote a price for you.';
    case QuoteDeclined = 'The vendor cannot make a price for this.';
    case QuoteYes = 'The centre said yes. The order is there.';
    case QuoteNo = 'The centre does not take this price.';
    case QuoteEnds = 'A price ends in 3 days. Say yes or no before.';
    case QuoteWaits = 'Somebody asks you to say yes to a price.';
}
