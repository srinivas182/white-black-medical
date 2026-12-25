<?php

declare(strict_types=1);

namespace App\Buying;

/** What a message about an order can say. Fixed sentences only: nobody can put a name or a reason into a message. */
enum News: string
{
    case VendorSaidYes = 'The vendor said yes.';
    case ComesLater = 'The vendor said yes, but it comes later than the store said. You can cancel it free.';
    case VendorSaidNo = 'The vendor said no. Nothing is to pay.';
    case OnTheWay = 'It is on the way.';
    case VendorCancelled = 'The vendor cancelled it.';
    case NoPaymentFound = 'The vendor did not find your payment. Please look at your bank.';
    case NoAnswer = 'The vendor has not answered in time. Wait, or cancel it free.';
    case NotThere = 'It should have been there. Wait, or cancel it free.';
    case TakenBack = 'The vendor takes it back.';
    case NotTakenBack = 'The vendor does not take it back. You can ask us to decide.';
    case SolvedPleaseCheck = 'The vendor says it is solved. Please check.';
    case NotSolved = 'The vendor did not solve it in time. You can ask us to decide.';
    case Decided = 'Black and White Medicals has decided.';
    case CentreCancelled = 'The centre cancelled it. Do not send it.';
    case CentrePaid = 'The centre says it has paid. Look at your bank, then say if the money is there.';
    case SomethingComesBack = 'The centre wants to send something back. Please answer.';
    case AskedReferee = 'The centre asked us to decide. You can read it now.';
    case YourAnswerIsLate = 'Your answer is late. The centre can cancel it free now.';
    case CameToYou = 'It came to your branch, because another one could not take it. Please answer.';
    case NobodyTookIt = 'No branch can send it. Head office has to answer.';
    case HeadOfficeGaveIt = 'Head office gave it to your branch.';
    case HqGaveIt = 'It is late. We gave it to your branch. Please answer now.';
    case AnotherBranch = 'Another branch of the vendor looks at it now.';
    case AnotherVendor = 'It is late. We found another vendor. You decide.';
    case HqWrote = 'We wrote something about it.';
    case YourGoodsAreLate = 'It should have arrived. The centre can cancel it free now.';
}
